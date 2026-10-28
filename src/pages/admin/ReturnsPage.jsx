import React, { useState, useRef } from 'react';
import { Loader2 } from 'lucide-react';
import { useToast } from '../../components/Toast';
import { exportTableToExcel } from '../../utils/export';

export default function ReturnsPage() {
  const toast = useToast();
  const [returns] = useState([]); // Temporary mock data
  const todayStr = new Date().toISOString().split('T')[0];
  const dateFromRef = useRef(null);
  const dateToRef = useRef(null);

  const handleExportExcel = () => {
    if(exportTableToExcel('returns-table', 'LichSuHoanHang')) {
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

  return (
    <div className="min-h-full bg-[#f8fafc] p-6 font-sans">
      <h1 className="text-xl font-bold text-[#1e40af] m-0 mb-6">Lịch sử hoàn hàng</h1>

      {/* Date Filter Section */}
      <div className="bg-white rounded-lg border border-slate-200 shadow-xs p-5 mb-5">
        <div className="flex items-end gap-4 mb-3">
          <div className="flex-1">
            <label className="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">Từ ngày</label>
            <input 
              ref={dateFromRef}
              type="date" 
              defaultValue={todayStr}
              max={todayStr}
              className="w-full h-[42px] px-3 border border-slate-200 rounded-md focus:border-[#2563eb] focus:ring-1 focus:ring-[#2563eb] outline-hidden text-sm text-slate-700 bg-slate-50" 
            />
          </div>
          <div className="flex-1">
            <label className="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">Đến ngày</label>
            <input 
              ref={dateToRef}
              type="date" 
              defaultValue={todayStr}
              max={todayStr}
              className="w-full h-[42px] px-3 border border-slate-200 rounded-md focus:border-[#2563eb] focus:ring-1 focus:ring-[#2563eb] outline-hidden text-sm text-slate-700 bg-slate-50" 
            />
          </div>
          <button onClick={handleFilterByDate} className="flex-[1.5] h-[42px] bg-[#2563eb] text-white text-[14px] font-medium rounded-md hover:bg-[#1d4ed8] transition-colors shadow-xs">
            Lọc theo ngày
          </button>
          <button onClick={handleToday} className="flex-1 h-[42px] bg-white border border-slate-200 text-slate-600 text-[14px] font-medium rounded-md hover:bg-slate-50 transition-colors shadow-xs">
            Hôm nay
          </button>
        </div>
        <div className="flex justify-between items-center text-[12px] text-slate-500">
          <span className="italic">Đang hiển thị dữ liệu ngày {new Date().toLocaleDateString('vi-VN', {day:'2-digit', month:'2-digit', year:'numeric'})}.</span>
          <span className="flex items-center gap-1.5"><Loader2 className="w-3.5 h-3.5 animate-spin text-blue-500" /> Đang tải dữ liệu...</span>
        </div>
      </div>

      {/* Stats Grid */}
      <div className="grid grid-cols-3 gap-5 mb-5">
        <div className="bg-white rounded-xl border border-slate-200 shadow-xs p-5 flex flex-col justify-center">
          <div className="text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Phiếu hoàn</div>
          <div className="text-3xl font-light text-slate-800 mb-1">0</div>
          <div className="text-[12px] text-slate-400">Số phiếu hoàn trong khoảng chọn</div>
        </div>
        <div className="bg-blue-50/50 rounded-xl border border-blue-100 shadow-xs p-5 flex flex-col justify-center">
          <div className="text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-1">Tổng tiền hoàn</div>
          <div className="text-3xl font-light text-slate-800 mb-1">0đ</div>
          <div className="text-[12px] text-slate-500">Tổng giá trị đã hoàn</div>
        </div>
        <div className="bg-red-50/30 rounded-xl border border-red-100/50 shadow-xs p-5 flex flex-col justify-center">
          <div className="text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">Khách hoàn</div>
          <div className="text-3xl font-light text-slate-800 mb-1">0</div>
          <div className="text-[12px] text-slate-400">Số khách có phát sinh hoàn hàng</div>
        </div>
      </div>

      {/* Data Table Section */}
      <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
        
        {/* Table Header */}
        <div className="px-6 py-4 border-b border-slate-100 flex justify-between items-start">
          <div>
            <h2 className="text-lg font-bold text-slate-800 m-0">Danh sách phiếu hoàn</h2>
            <p className="text-[13px] text-slate-500 mt-1 mb-0">Chọn một dòng để mở bảng chi tiết trượt từ bên phải.</p>
          </div>
          <button 
            onClick={handleExportExcel}
            className="px-4 py-1.5 bg-[#2563eb] text-white text-[13px] font-medium rounded-sm hover:bg-[#1d4ed8] transition-colors shadow-xs mt-2"
          >
            Xuất Excel
          </button>
        </div>

        <div className="overflow-x-auto p-3">
          <table id="returns-table" className="w-full text-left border-collapse min-w-[1000px]">
            <thead>
              <tr>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-700 border-b-0 w-[12%]">Mã hoàn</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-700 border-b-0 w-[12%]">Đơn gốc</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-700 border-b-0 w-[15%]">Khách hàng</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-700 border-b-0 w-[12%]">Thu ngân</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-700 border-b-0 w-[10%]">SL dòng</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-700 border-b-0 w-[12%]">Tiền hoàn</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-700 border-b-0 w-[12%]">Ngày hoàn</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-700 border-b-0 w-[15%]">Lý do</th>
              </tr>
              {/* Filter Row */}
              <tr>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc mã hoàn" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-white" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc đơn gốc" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-white" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc khách hàng" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-white" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc thu ngân" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-white" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc SL dòng" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-white" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc tiền hoàn" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-white" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc ngày hoàn" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-white" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc lý do" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-white" />
                </td>
              </tr>
            </thead>
            <tbody>
              {returns.length === 0 ? (
                <tr>
                  <td colSpan="8" className="py-16 text-center text-[13px] text-slate-500">
                    <div className="flex items-center justify-center gap-2">
                      <Loader2 className="w-4 h-4 animate-spin text-blue-500" />
                      <span>Đang tải lịch sử hoàn hàng...</span>
                    </div>
                  </td>
                </tr>
              ) : (
                returns.map((ret, i) => (
                  <tr key={i} className="hover:bg-slate-50 border-b border-slate-50 last:border-0 transition-colors cursor-pointer">
                    <td className="py-3 px-3 text-[13px] font-medium text-[#2563eb]">{ret.id}</td>
                    <td className="py-3 px-3 text-[13px] font-medium text-slate-700">{ret.originalOrder}</td>
                    <td className="py-3 px-3 text-[13px] text-slate-600">{ret.customer}</td>
                    <td className="py-3 px-3 text-[13px] text-slate-600">{ret.cashier}</td>
                    <td className="py-3 px-3 text-[13px] text-slate-600">{ret.linesCount}</td>
                    <td className="py-3 px-3 text-[13px] font-medium text-slate-700">{ret.total}</td>
                    <td className="py-3 px-3 text-[13px] text-slate-500">{ret.date}</td>
                    <td className="py-3 px-3 text-[13px] text-slate-500 truncate max-w-[150px]">{ret.reason}</td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}
