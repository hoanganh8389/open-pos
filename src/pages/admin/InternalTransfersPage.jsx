import React from 'react';

export default function InternalTransfersPage() {
  const mockTransfers = []; // Using empty array to show the empty state from screenshot

  return (
    <div className="min-h-full bg-[#f8fafc] p-6 font-sans">
      <div className="mb-6">
        <h1 className="text-xl font-bold text-[#1e40af] m-0">Phiếu luân chuyển nội bộ</h1>
        <p className="text-[12px] text-slate-500 mt-1 mb-0">Chỉ hiển thị phiếu chuyển nội bộ liên quan trực tiếp đến shop hiện tại.</p>
      </div>

      {/* Filter Section */}
      <div className="bg-white rounded-lg border border-slate-200 shadow-xs p-4 mb-5">
        <div className="flex gap-4">
          <div className="flex-2">
            <label className="block text-[11px] font-medium text-slate-500 mb-2">Tìm mã phiếu / mã chứng từ / ghi chú</label>
            <input 
              type="text" 
              placeholder="Nhập từ khóa..." 
              className="w-full h-9 px-3 border border-slate-200 rounded-sm text-[13px] outline-hidden focus:border-[#2563eb] bg-white" 
            />
          </div>
          <div className="flex-1">
            <label className="block text-[11px] font-medium text-slate-500 mb-2">Hướng phiếu</label>
            <select className="w-full h-9 px-3 border border-slate-200 rounded-sm text-[13px] outline-hidden focus:border-[#2563eb] bg-white">
              <option>Tất cả</option>
            </select>
          </div>
          <div className="flex-1">
            <label className="block text-[11px] font-medium text-slate-500 mb-2">Trạng thái duyệt</label>
            <select className="w-full h-9 px-3 border border-slate-200 rounded-sm text-[13px] outline-hidden focus:border-[#2563eb] bg-white">
              <option>Tất cả</option>
            </select>
          </div>
        </div>
      </div>

      {/* Table Section */}
      <div className="bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden">
        <div className="overflow-x-auto p-4">
          <table className="w-full text-left border-collapse min-w-[900px]">
            <thead>
              <tr className="border-b border-slate-100">
                <th className="pb-3 px-2 text-[12px] font-bold text-slate-700 w-[12%]">Mã phiếu</th>
                <th className="pb-3 px-2 text-[12px] font-bold text-slate-700 w-[10%]">Hướng</th>
                <th className="pb-3 px-2 text-[12px] font-bold text-slate-700 w-[20%]">Shop đối ứng</th>
                <th className="pb-3 px-2 text-[12px] font-bold text-slate-700 w-[15%]">Ngày phiếu</th>
                <th className="pb-3 px-2 text-[12px] font-bold text-slate-700 text-center w-[10%]">Số dòng</th>
                <th className="pb-3 px-2 text-[12px] font-bold text-slate-700 text-center w-[10%]">Tổng SL</th>
                <th className="pb-3 px-2 text-[12px] font-bold text-slate-700 text-center w-[10%]">Duyệt</th>
                <th className="pb-3 px-2 text-[12px] font-bold text-slate-700 text-center w-[13%]">Nhận hàng</th>
              </tr>
            </thead>
            <tbody>
              {mockTransfers.length === 0 ? (
                <tr>
                  <td colSpan="8" className="py-10 text-center text-[12px] text-slate-400">
                    Không có phiếu nội bộ phù hợp.
                  </td>
                </tr>
              ) : (
                mockTransfers.map((item, i) => (
                  <tr key={i} className="hover:bg-slate-50 border-b border-slate-50 last:border-0 transition-colors">
                    <td className="py-3 px-2 text-[13px] font-medium text-[#2563eb]">{item.id}</td>
                    <td className="py-3 px-2 text-[13px] font-medium text-slate-700">{item.direction}</td>
                    <td className="py-3 px-2 text-[13px] font-medium text-slate-700">{item.store}</td>
                    <td className="py-3 px-2 text-[13px] text-slate-500">{item.date}</td>
                    <td className="py-3 px-2 text-[13px] text-slate-600 text-center">{item.lines}</td>
                    <td className="py-3 px-2 text-[13px] text-slate-600 text-center">{item.qty}</td>
                    <td className="py-3 px-2 text-[13px] text-center">
                      <span className="px-2 py-0.5 rounded-sm text-[11px] font-medium bg-slate-100 text-slate-500">{item.approvedStatus}</span>
                    </td>
                    <td className="py-3 px-2 text-[13px] text-center">
                      <span className="px-2 py-0.5 rounded-sm text-[11px] font-medium bg-slate-100 text-slate-500">{item.receivedStatus}</span>
                    </td>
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
