import React, { useState, useRef } from 'react';
import { useToast } from '../../components/Toast';

export default function OrdersPage() {
  const toast = useToast();
  const [orders] = useState([]); // Temporary mock data for now
  const todayStr = new Date().toISOString().split('T')[0];
  const dateFromRef = useRef(null);
  const dateToRef = useRef(null);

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
      <div className="flex items-center justify-between mb-6">
        <h1 className="text-xl font-bold text-[#1e40af] m-0">Lịch sử đơn hàng</h1>
      </div>

      {/* Date Filter Section */}
      <div className="bg-white rounded-lg border border-slate-200 shadow-xs p-5 mb-5">
        <div className="flex items-end gap-4">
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
      </div>

      {/* Data Table Section */}
      <div className="bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse min-w-[1000px]">
            <thead>
              <tr>
                <th className="pt-4 pb-2 px-4 text-[12px] font-bold text-slate-600 border-b-0">Mã đơn</th>
                <th className="pt-4 pb-2 px-4 text-[12px] font-bold text-slate-600 border-b-0">Khách hàng</th>
                <th className="pt-4 pb-2 px-4 text-[12px] font-bold text-slate-600 border-b-0">SĐT</th>
                <th className="pt-4 pb-2 px-4 text-[12px] font-bold text-slate-600 border-b-0">Thanh toán</th>
                <th className="pt-4 pb-2 px-4 text-[12px] font-bold text-slate-600 border-b-0">Tổng tiền</th>
                <th className="pt-4 pb-2 px-4 text-[12px] font-bold text-slate-600 border-b-0">Số món</th>
                <th className="pt-4 pb-2 px-4 text-[12px] font-bold text-slate-600 border-b-0">Ngày tạo</th>
                <th className="pt-4 pb-2 px-4 text-[12px] font-bold text-slate-600 border-b-0">Ghi chú</th>
              </tr>
              {/* Filter Row */}
              <tr>
                <td className="px-3 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc mã" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[12px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-3 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc khách" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[12px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-3 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc SĐT" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[12px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-3 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc thanh toán" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[12px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-3 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc tiền" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[12px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-3 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc số món" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[12px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-3 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc ngày" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[12px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-3 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc ghi chú" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[12px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
              </tr>
            </thead>
            <tbody>
              {orders.length === 0 ? (
                <tr>
                  <td colSpan="8" className="py-16 text-center text-[13px] text-slate-500 bg-slate-50/50">
                    Chưa có đơn hàng nào.
                  </td>
                </tr>
              ) : (
                orders.map((order, i) => (
                  <tr key={i} className="hover:bg-slate-50 border-b border-slate-50 last:border-0 transition-colors cursor-pointer">
                    <td className="py-3 px-4 text-[13px] font-medium text-slate-700">{order.id}</td>
                    <td className="py-3 px-4 text-[13px] text-slate-600">{order.customer}</td>
                    <td className="py-3 px-4 text-[13px] text-slate-600">{order.phone}</td>
                    <td className="py-3 px-4 text-[13px] text-slate-600">{order.payment}</td>
                    <td className="py-3 px-4 text-[13px] font-medium text-slate-700">{order.total}</td>
                    <td className="py-3 px-4 text-[13px] text-slate-600">{order.itemsCount}</td>
                    <td className="py-3 px-4 text-[13px] text-slate-500">{order.date}</td>
                    <td className="py-3 px-4 text-[13px] text-slate-500 truncate max-w-[150px]">{order.note}</td>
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
