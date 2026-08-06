import React from 'react';
import { BarChart2 } from 'lucide-react';

export default function DashboardPage() {
  const todayStr = new Date().toISOString().split('T')[0];
  const todayFormatted = new Date().toLocaleDateString('vi-VN', {day:'2-digit', month:'2-digit', year:'numeric'});

  const handleExportExcel = () => {
    const content = `
      <html xmlns:x="urn:schemas-microsoft-com:office:excel">
        <head>
          <meta charset="utf-8">
        </head>
        <body>
          <table>
            <tr><th colSpan="7" style={{fontSize: '16px', textAlign: 'left'}}>Thống kê bán hàng - {todayFormatted}</th></tr>
            <tr></tr>
            <tr>
              <th>#</th>
              <th>Sản phẩm</th>
              <th>SKU</th>
              <th>Tồn đầu</th>
              <th>Số lượng</th>
              <th>Doanh thu</th>
              <th>Tồn cuối</th>
            </tr>
            <tr>
              <td colspan="7">Chưa có dữ liệu sản phẩm trong khoảng thời gian đã chọn.</td>
            </tr>
          </table>
        </body>
      </html>
    `;
    const blob = new Blob([content], { type: 'application/vnd.ms-excel' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'thong-ke-ban-hang-31-07-2026.xls';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  };

  return (
    <div className="min-h-full bg-[#f0f0f1] p-5 font-sans">
      <div className="flex flex-col gap-5">
        {/* Main Card */}
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
          
          {/* Header */}
          <div className="flex items-center justify-between px-6 py-4 border-b border-slate-100">
            <h2 className="text-[20px] font-semibold text-[#1e40af] m-0">Thống kê bán hàng</h2>
            <button 
              onClick={handleExportExcel}
              className="px-4 py-1.5 bg-[#2563eb] text-white text-[13px] font-medium rounded hover:bg-[#1d4ed8] transition-colors"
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
                  <input type="date" defaultValue={todayStr} max={todayStr} className="w-full h-10 px-3 border border-slate-200 rounded focus:border-[#2563eb] focus:outline-none text-sm text-slate-700" />
                </div>
              </div>
              <div className="flex-1">
                <label className="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-2">Đến ngày</label>
                <div className="relative">
                  <input type="date" defaultValue={todayStr} max={todayStr} className="w-full h-10 px-3 border border-slate-200 rounded focus:border-[#2563eb] focus:outline-none text-sm text-slate-700" />
                </div>
              </div>
              <button className="flex-[1.5] h-10 bg-[#2563eb] text-white text-[13px] font-medium rounded hover:bg-[#1d4ed8] transition-colors">
                Lọc theo ngày
              </button>
              <button className="flex-1 h-10 bg-white border border-slate-200 text-slate-600 text-sm font-medium rounded hover:bg-slate-50 transition-colors">Hôm nay</button>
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
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mb-10">
          <div className="p-6">
            <h2 className="text-[16px] font-bold text-slate-700 m-0">Thống kê sản phẩm</h2>
            <p className="text-[13px] text-slate-500 mt-1 mb-5">Theo dõi toàn bộ hàng bán và hàng tặng trong khoảng thời gian đã chọn.</p>
            
            <div className="flex gap-1 mb-5 bg-slate-50 rounded-lg p-1 w-fit border border-slate-100">
              <button className="px-5 py-1.5 bg-white border border-slate-200 text-[#2563eb] text-[13px] font-medium rounded-md shadow-sm">Tất cả</button>
              <button className="px-5 py-1.5 text-slate-600 text-[13px] font-medium hover:bg-slate-100 rounded-md transition-colors">Hàng bán</button>
              <button className="px-5 py-1.5 text-slate-600 text-[13px] font-medium hover:bg-slate-100 rounded-md transition-colors">Hàng tặng</button>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full text-left border-collapse">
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
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc #" className="w-full px-2 py-1.5 border border-slate-200 rounded text-[11px] outline-none focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc sản phẩm" className="w-full px-2 py-1.5 border border-slate-200 rounded text-[11px] outline-none focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc SKU" className="w-full px-2 py-1.5 border border-slate-200 rounded text-[11px] outline-none focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc tồn đầu" className="w-full px-2 py-1.5 border border-slate-200 rounded text-[11px] outline-none focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc số lượng" className="w-full px-2 py-1.5 border border-slate-200 rounded text-[11px] outline-none focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc doanh thu" className="w-full px-2 py-1.5 border border-slate-200 rounded text-[11px] outline-none focus:border-[#2563eb]" /></td>
                    <td className="p-2 border-b border-slate-100"><input type="text" placeholder="Lọc tồn cuối" className="w-full px-2 py-1.5 border border-slate-200 rounded text-[11px] outline-none focus:border-[#2563eb]" /></td>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td colSpan="7" className="py-12 text-center text-[13px] text-slate-500">
                      Chưa có dữ liệu sản phẩm trong khoảng thời gian đã chọn.
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        
        {/* Floating Action Button */}
        <div className="fixed bottom-6 right-6 z-50">
          <button className="px-6 py-2.5 bg-[#2563eb] text-white text-[13px] font-medium rounded-full shadow-lg hover:bg-[#1d4ed8] hover:shadow-xl transition-all">
            Giờ đông khách
          </button>
        </div>

      </div>
    </div>
  );
}
