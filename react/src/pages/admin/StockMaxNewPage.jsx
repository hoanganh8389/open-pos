import React, { useState } from 'react';
import { useToast } from '../../components/Toast';

export default function StockMaxNewPage() {
  const toast = useToast();
  const [activeTab, setActiveTab] = useState('requests');
  const [searchTerm, setSearchTerm] = useState('');
  const [statusFilter, setStatusFilter] = useState('');

  const mockRequests = [
    { id: 'SMN-001', title: 'Đăng ký max sản phẩm Mùa Thu 2026', date: '25/07/2026', itemCount: 40, status: 'submitted', statusLabel: 'Chờ kho duyệt' },
    { id: 'SMN-002', title: 'Đăng ký max BST Tết 2027', date: '20/07/2026', itemCount: 120, status: 'approved', statusLabel: 'Đã duyệt' },
  ];

  const statusColors = {
    submitted: 'bg-amber-50 text-amber-600 border-amber-200',
    approved: 'bg-emerald-50 text-emerald-600 border-emerald-200',
    applied: 'bg-blue-50 text-blue-600 border-blue-200',
    cancelled: 'bg-red-50 text-red-600 border-red-200',
  };

  return (
    <div className="min-h-full bg-[#f8fafc] p-6 font-sans">
      <div className="flex items-center justify-between mb-4">
        <div>
          <h1 className="text-xl font-bold text-[#1e40af] m-0">Đăng ký Max cho sản phẩm mới (chưa có mã)</h1>
          <div className="text-xs text-slate-500 mt-1">Shop hiện tại · Blog ID 1</div>
        </div>
        <div className="flex gap-2">
          <button onClick={() => setActiveTab('create')} className="px-3 py-2 rounded-lg text-sm text-white bg-[#2563eb] hover:bg-[#1d4ed8] font-medium">
            + Tạo phiếu đăng ký
          </button>
          <button onClick={() => toast('Đã tải lại danh sách phiếu!', 'success')} className="px-3 py-2 rounded-lg text-sm border border-slate-300 bg-white text-slate-700 hover:bg-slate-50">
            Tải lại
          </button>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex gap-2 mb-4 border-b border-slate-200">
        <button
          className={`px-4 py-2 text-sm font-medium border-b-2 transition-colors ${activeTab === 'requests' ? 'border-[#2563eb] text-[#2563eb]' : 'border-transparent text-slate-500 hover:border-slate-300'}`}
          onClick={() => setActiveTab('requests')}>
          📋 Danh sách phiếu
        </button>
        <button
          className={`px-4 py-2 text-sm font-medium border-b-2 transition-colors ${activeTab === 'create' ? 'border-[#2563eb] text-[#2563eb]' : 'border-transparent text-slate-500 hover:border-slate-300'}`}
          onClick={() => setActiveTab('create')}>
          ✏️ Tạo phiếu
        </button>
      </div>

      {/* Panel: Danh sách phiếu */}
      {activeTab === 'requests' && (
        <div className="bg-white rounded-xl shadow-xs border border-slate-200 p-4">
          <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-4">
            <div>
              <h5 className="text-base font-semibold text-slate-900 m-0">Phiếu đăng ký Max hàng mới</h5>
              <p className="text-sm text-slate-600 mt-1 m-0">Shop tạo phiếu đăng ký max cho hàng chưa có mã SKU trên hệ thống.</p>
            </div>
            <div className="flex gap-2">
              <input type="search" value={searchTerm} onChange={e => setSearchTerm(e.target.value)}
                className="px-3 py-2 border border-slate-300 rounded-lg text-sm w-full md:w-64 outline-hidden focus:border-[#2563eb]" placeholder="Tìm mã phiếu, tên hàng, ghi chú..." />
              <select value={statusFilter} onChange={e => setStatusFilter(e.target.value)}
                className="px-3 py-2 border border-slate-300 rounded-lg text-sm outline-hidden focus:border-[#2563eb]">
                <option value="">Tất cả trạng thái</option>
                <option value="submitted">Chờ kho duyệt</option>
                <option value="approved">Đã duyệt</option>
                <option value="applied">Đã cập nhật max</option>
                <option value="cancelled">Đã hủy</option>
              </select>
            </div>
          </div>

          <div className="space-y-3">
            {mockRequests.filter(r => !statusFilter || r.status === statusFilter).map(req => (
              <div key={req.id} className="border border-slate-200 rounded-xl p-4 hover:border-blue-300 hover:shadow-xs transition-all cursor-pointer">
                <div className="flex items-center justify-between mb-2">
                  <span className="text-sm font-bold text-[#2563eb]">{req.id}</span>
                  <span className={`px-2.5 py-1 rounded-full text-[11px] font-medium border ${statusColors[req.status]}`}>{req.statusLabel}</span>
                </div>
                <h4 className="text-sm font-semibold text-slate-800 m-0 mb-1">{req.title}</h4>
                <div className="flex items-center gap-4 text-xs text-slate-500">
                  <span>📅 {req.date}</span>
                  <span>📦 {req.itemCount} sản phẩm</span>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Panel: Tạo phiếu */}
      {activeTab === 'create' && (
        <div className="bg-white rounded-xl shadow-xs border border-slate-200 p-4">
          <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-4">
            <div>
              <h5 className="text-base font-semibold text-slate-900 m-0">Tạo phiếu đăng ký Max hàng mới</h5>
              <p className="text-sm text-slate-600 mt-1 m-0">Nhập tên hàng mới, đơn vị, số lượng dự kiến. Kho sẽ xác nhận và tạo mã khi duyệt phiếu.</p>
            </div>
            <button onClick={() => toast('Đã tạo phiếu đăng ký mới thành công!', 'success')} className="px-3 py-2 rounded-lg text-sm text-white bg-[#2563eb] hover:bg-[#1d4ed8] font-medium self-start">Tạo phiếu</button>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Tiêu đề phiếu</label>
              <input type="text" className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm outline-hidden focus:border-[#2563eb]" placeholder="VD: Đăng ký hàng mới tháng 8" />
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1">Ghi chú phiếu</label>
              <input type="text" className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm outline-hidden focus:border-[#2563eb]" placeholder="Ghi chú cho kho" />
            </div>
          </div>

          {/* Items table placeholder */}
          <div className="overflow-x-auto border border-slate-200 rounded-lg">
            <table className="w-full text-sm min-w-[800px]">
              <thead>
                <tr className="text-left text-slate-600 border-b bg-slate-50">
                  <th className="py-2 px-3 w-14">#</th>
                  <th className="py-2 px-3">Tên hàng mới</th>
                  <th className="py-2 px-3 w-24">Đơn vị</th>
                  <th className="py-2 px-3 w-28">Giá dự kiến</th>
                  <th className="py-2 px-3 w-28">Số lượng</th>
                  <th className="py-2 px-3 w-16"></th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td colSpan="6" className="text-center text-slate-400 py-8">
                    Nhấn nút "+ Thêm dòng" bên dưới để bắt đầu nhập hàng mới.
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div className="mt-3 flex justify-between items-center">
            <button onClick={() => toast('Tính năng thêm dòng đang được phát triển!', 'info')} className="text-sm text-blue-600 hover:text-blue-700 font-medium">+ Thêm dòng</button>
            <div className="text-sm text-slate-600">Tổng số dòng: <strong>0</strong></div>
          </div>
        </div>
      )}
    </div>
  );
}
