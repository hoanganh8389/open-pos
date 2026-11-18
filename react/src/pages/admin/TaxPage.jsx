import React, { useState } from 'react';
import { useToast } from '../../components/Toast';

export default function TaxPage() {
  const toast = useToast();
  const today = new Date().toISOString().split('T')[0];
  const [dateFrom, setDateFrom] = useState(today);
  const [dateTo, setDateTo] = useState(today);
  const [ageFilter, setAgeFilter] = useState('all');
  const [statusFilter, setStatusFilter] = useState('all');
  const [invoices, setInvoices] = useState([
    { id: 1, orderCode: 'HD1_A8F2K', total: '1,250,000đ', date: '31/07/2026 14:30', taxStatus: 'success', taxStatusLabel: 'Thành công', customerName: 'Nguyễn Thị Lan' },
    { id: 2, orderCode: 'HD1_B9X3M', total: '540,000đ', date: '31/07/2026 15:45', taxStatus: 'unsent', taxStatusLabel: 'Chưa gửi', customerName: 'Trần Văn Minh' },
    { id: 3, orderCode: 'HD1_C1L0P', total: '3,100,000đ', date: '30/07/2026 09:15', taxStatus: 'success', taxStatusLabel: 'Thành công', customerName: 'Lê Hoàng Mai' },
    { id: 4, orderCode: 'HD1_D4V9N', total: '890,000đ', date: '30/07/2026 11:20', taxStatus: 'failed', taxStatusLabel: 'Lỗi', customerName: 'Phạm Đức Long' },
  ]);

  const handleRefresh = () => {
    toast('Đã làm mới dữ liệu hóa đơn thuế!', 'success');
  };

  const handleSendTax = (id) => {
    setInvoices(prev => prev.map(inv => inv.id === id ? { ...inv, taxStatus: 'success', taxStatusLabel: 'Thành công' } : inv));
    toast('Gửi hóa đơn thuế thành công!', 'success');
  };

  const handleResendTax = (id) => {
    setInvoices(prev => prev.map(inv => inv.id === id ? { ...inv, taxStatus: 'success', taxStatusLabel: 'Thành công' } : inv));
    toast('Gửi lại hóa đơn thuế thành công!', 'success');
  };



  const statusColors = {
    success: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    failed: 'bg-red-50 text-red-700 border-red-200',
    unsent: 'bg-amber-50 text-amber-700 border-amber-200',
  };

  const filtered = invoices.filter(inv => statusFilter === 'all' || inv.taxStatus === statusFilter);

  return (
    <div className="min-h-full bg-[#f8fafc] p-6 font-sans">
      <div className="flex items-center justify-between mb-4">
        <div>
          <h1 className="text-xl font-bold text-[#1e40af] m-0">Danh sách gửi hóa đơn thuế</h1>
          <p className="text-sm text-slate-500 mt-1 mb-0">Theo dõi đơn thành công / lỗi / chưa gửi lên cục thuế điện tử Viettel.</p>
        </div>
        <button onClick={handleRefresh} className="px-4 py-2 bg-white border border-slate-200 text-slate-700 text-sm font-semibold rounded-md hover:bg-slate-50 transition-colors shadow-xs">
          Làm mới
        </button>
      </div>

      {/* Filter bar */}
      <div className="bg-white rounded-xl border border-slate-200 shadow-xs p-4 mb-6">
        <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
          <div>
            <label className="block text-xs font-medium text-slate-500 mb-1">Từ ngày</label>
            <input type="date" value={dateFrom} onChange={e => setDateFrom(e.target.value)} max={today}
              className="w-full h-9 px-3 border border-slate-200 rounded-md text-sm outline-hidden focus:border-[#2563eb]" />
          </div>
          <div>
            <label className="block text-xs font-medium text-slate-500 mb-1">Đến ngày</label>
            <input type="date" value={dateTo} onChange={e => setDateTo(e.target.value)} max={today}
              className="w-full h-9 px-3 border border-slate-200 rounded-md text-sm outline-hidden focus:border-[#2563eb]" />
          </div>
          <div>
            <label className="block text-xs font-medium text-slate-500 mb-1">Nhóm tuổi sữa</label>
            <select value={ageFilter} onChange={e => setAgeFilter(e.target.value)}
              className="w-full h-9 px-3 border border-slate-200 rounded-md text-sm outline-hidden focus:border-[#2563eb]">
              <option value="all">Tất cả đơn</option>
              <option value="under24">Có SP dưới 24 tháng</option>
              <option value="over24">Chỉ SP trên 24 tháng</option>
            </select>
          </div>
          <div>
            <label className="block text-xs font-medium text-slate-500 mb-1">Trạng thái gửi thuế</label>
            <select value={statusFilter} onChange={e => setStatusFilter(e.target.value)}
              className="w-full h-9 px-3 border border-slate-200 rounded-md text-sm outline-hidden focus:border-[#2563eb]">
              <option value="all">Tất cả</option>
              <option value="success">Thành công</option>
              <option value="failed">Lỗi</option>
              <option value="unsent">Chưa gửi</option>
            </select>
          </div>
        </div>
      </div>

      {/* Table */}
      {filtered.length === 0 ? (
        <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
          Không có hóa đơn nào theo bộ lọc hiện tại.
        </div>
      ) : (
        <div className="space-y-3">
          {filtered.map(inv => (
            <div key={inv.id} className="bg-white rounded-xl border border-slate-200 shadow-xs p-4 hover:border-blue-300 transition-colors cursor-pointer">
              <div className="flex items-center justify-between mb-2">
                <div className="flex items-center gap-3">
                  <span className="text-sm font-bold text-[#2563eb]">{inv.orderCode}</span>
                  <span className="text-xs text-slate-400">{inv.date}</span>
                </div>
                <span className={`px-2.5 py-1 rounded-full text-[11px] font-medium border ${statusColors[inv.taxStatus]}`}>
                  {inv.taxStatusLabel}
                </span>
              </div>
              <div className="flex items-center justify-between">
                <span className="text-sm text-slate-600">{inv.customerName}</span>
                <span className="text-sm font-semibold text-slate-800">{inv.total}</span>
              </div>
              {inv.taxStatus === 'failed' && (
                <div className="mt-2 pt-2 border-t border-slate-100 flex justify-end">
                  <button onClick={() => handleResendTax(inv.id)} className="text-xs text-blue-600 hover:underline font-medium">Gửi lại lên cục thuế</button>
                </div>
              )}
              {inv.taxStatus === 'unsent' && (
                <div className="mt-2 pt-2 border-t border-slate-100 flex justify-end">
                  <button onClick={() => handleSendTax(inv.id)} className="text-xs text-blue-600 hover:underline font-medium">Gửi lên cục thuế</button>
                </div>
              )}
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
