import React, { useState } from 'react';

export default function TransferRequestsPage() {
  const [receiveShop, setReceiveShop] = useState('');

  const mockShops = [
    { id: 1, name: 'CH Quận 1' },
    { id: 2, name: 'CH Quận 3' },
    { id: 3, name: 'CH Gò Vấp' },
    { id: 4, name: 'Kho Tổng (TP HCM)' },
  ];

  return (
    <div className="min-h-full bg-[#f8fafc] p-6 font-sans">
      <div className="flex items-center justify-between mb-4">
        <h1 className="text-xl font-bold text-[#1e40af] m-0">Tạo phiếu đề nghị điều chuyển</h1>
        <span className="text-sm text-slate-500 hover:text-slate-700 cursor-pointer">← Danh sách phiếu</span>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
        {/* Form */}
        <div className="lg:col-span-2 bg-white rounded-xl shadow-sm border border-slate-200 p-4">
          <h2 className="text-sm font-semibold text-slate-700 mb-3">Thông tin phiếu</h2>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
              <label className="text-xs text-slate-600">Shop gửi</label>
              <input type="text" className="w-full mt-1 border border-slate-200 rounded-lg px-3 py-2 text-sm bg-slate-50" readOnly value="CH Quận 1 (Hiện tại)" />
            </div>
            <div>
              <label className="text-xs text-slate-600">Shop nhận</label>
              <select value={receiveShop} onChange={e => setReceiveShop(e.target.value)}
                className="w-full mt-1 border border-slate-200 rounded-lg px-3 py-2 text-sm outline-none focus:border-[#2563eb]">
                <option value="">-- Chọn shop nhận --</option>
                {mockShops.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
              </select>
            </div>
            <div className="md:col-span-2">
              <label className="text-xs text-slate-600">Ghi chú phiếu</label>
              <textarea rows="2" className="w-full mt-1 border border-slate-200 rounded-lg px-3 py-2 text-sm outline-none focus:border-[#2563eb]" placeholder="Ghi chú bổ sung (nếu có)" />
            </div>
          </div>
        </div>

        {/* Search */}
        <div className="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
          <h2 className="text-sm font-semibold text-slate-700 mb-3">Tìm sản phẩm</h2>
          <div className="relative">
            <input type="text" className="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm outline-none focus:border-[#2563eb]"
              placeholder="Nhập SKU hoặc tên sản phẩm..." />
          </div>
          <p className="text-xs text-slate-500 mt-2">Mẹo: nhập từ khóa để chọn nhanh sản phẩm vào phiếu.</p>
        </div>
      </div>

      {/* Items Table */}
      <div className="bg-white rounded-xl shadow-sm border border-slate-200 p-4">
        <div className="overflow-x-auto">
          <table className="w-full text-sm min-w-[900px]">
            <thead>
              <tr className="text-left text-slate-600 border-b">
                <th className="py-2 pr-2 w-14">#</th>
                <th className="py-2 pr-2 min-w-[170px]">SKU</th>
                <th className="py-2 pr-2 min-w-[300px]">Tên sản phẩm</th>
                <th className="py-2 pr-2 w-20">Đơn vị</th>
                <th className="py-2 pr-2 w-24">Số lượng</th>
                <th className="py-2 pr-2 w-28">Đơn giá</th>
                <th className="py-2 pr-2 w-32">Thành tiền</th>
                <th className="py-2 w-16"></th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td colSpan="8" className="text-center text-slate-400 py-6">
                  Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-slate-100 mt-3">
          <div className="text-sm text-slate-600">Tổng số dòng: <strong>0</strong></div>
          <button className="px-4 py-2 rounded-lg text-white text-sm font-medium bg-[#2563eb] hover:bg-[#1d4ed8]">
            Tạo phiếu đề nghị điều chuyển
          </button>
        </div>
      </div>
    </div>
  );
}
