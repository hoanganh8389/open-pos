import React, { useState } from 'react';
import { mockCustomers } from '../../data/mockCustomers';
import { useUIStore } from '../../store/useUIStore';

export default function CustomersPage() {
  const [searchTerm, setSearchTerm] = useState('');
  const { openCreateCustomerModal } = useUIStore();
  
  const filteredCustomers = mockCustomers.filter(c => 
    c.name.toLowerCase().includes(searchTerm.toLowerCase()) || 
    c.phone.includes(searchTerm)
  ).sort((a, b) => b.orderCount - a.orderCount);

  const handleExportExcel = () => {
    const headers = ['Tên khách hàng', 'Số điện thoại', 'Địa chỉ', 'Số đơn hàng'];
    const csvContent = [
      headers.join(','),
      ...filteredCustomers.map(c => 
        `"${c.name}","${c.phone || ''}","${c.address || ''}","${c.orderCount || 0}"`
      )
    ].join('\n');

    const blob = new Blob(["\uFEFF" + csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'danh_sach_khach_hang.csv';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
  };

  return (
    <div className="min-h-full bg-[#f8fafc] p-6 font-sans">
      <div className="flex items-center justify-between mb-6">
        <h1 className="text-xl font-bold text-[#1e40af] m-0">Quản lý khách hàng</h1>
        <div className="flex gap-2">
          <button 
            type="button"
            onClick={handleExportExcel}
            className="px-4 py-2 bg-[#0f172a] text-white text-[14px] font-medium rounded-md hover:bg-slate-800 transition-colors shadow-sm"
          >
            Xuất Excel
          </button>
          <button 
            onClick={() => openCreateCustomerModal()}
            className="px-4 py-2 bg-[#2563eb] text-white text-[14px] font-medium rounded-md hover:bg-[#1d4ed8] transition-colors shadow-sm"
          >
            + Thêm khách hàng
          </button>
        </div>
      </div>

      <div className="bg-white rounded-lg border border-slate-200 shadow-sm overflow-hidden">
        
        {/* Toolbar */}
        <div className="p-4 border-b border-slate-200 flex justify-between items-center bg-slate-50">
          <div className="flex gap-2">
            <select className="h-9 px-3 border border-slate-200 rounded-md text-[13px] outline-none focus:border-[#2563eb] bg-white">
              <option>Hành động hàng loạt</option>
              <option>Xóa</option>
            </select>
            <button 
              type="button"
              onClick={() => console.log('Hành động hàng loạt')}
              className="h-9 px-4 border border-slate-200 text-slate-700 bg-white rounded-md text-[13px] hover:bg-slate-50"
            >
              Áp dụng
            </button>
          </div>
          <div className="flex gap-3 items-center">
            <span className="text-[13px] text-slate-500">{filteredCustomers.length} khách hàng</span>
            <input 
              type="text" 
              placeholder="Tìm tên hoặc SĐT..." 
              value={searchTerm}
              onChange={(e) => setSearchTerm(e.target.value)}
              className="h-9 px-3 w-[250px] border border-slate-200 rounded-md text-[13px] outline-none focus:border-[#2563eb]" 
            />
          </div>
        </div>

        {/* Table */}
        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse min-w-[800px]">
            <thead>
              <tr className="bg-white border-b border-slate-200">
                <th className="py-3 px-4 text-[13px] font-bold text-slate-700 w-12"><input type="checkbox" className="rounded" /></th>
                <th className="py-3 px-4 text-[13px] font-bold text-slate-700">Tên khách hàng</th>
                <th className="py-3 px-4 text-[13px] font-bold text-slate-700">Số điện thoại</th>
                <th className="py-3 px-4 text-[13px] font-bold text-slate-700">Địa chỉ</th>
                <th className="py-3 px-4 text-[13px] font-bold text-slate-700 text-center">Số đơn hàng</th>
              </tr>
            </thead>
            <tbody>
              {filteredCustomers.length === 0 ? (
                <tr>
                  <td colSpan="5" className="py-12 text-center text-[13px] text-slate-500">
                    Không tìm thấy khách hàng nào.
                  </td>
                </tr>
              ) : (
                filteredCustomers.map(customer => (
                  <tr key={customer.id} className="hover:bg-slate-50 border-b border-slate-100 last:border-0 transition-colors">
                    <td className="py-3 px-4"><input type="checkbox" className="rounded" /></td>
                    <td 
                      className="py-3 px-4 text-[13px] font-medium text-[#2563eb] cursor-pointer hover:underline"
                      onClick={() => console.log('Xem chi tiết', customer.name)}
                    >
                      {customer.name}
                    </td>
                    <td className="py-3 px-4 text-[13px] text-slate-600">{customer.phone || '--'}</td>
                    <td className="py-3 px-4 text-[13px] text-slate-600 truncate max-w-[200px]">{customer.address || '--'}</td>
                    <td className="py-3 px-4 text-[13px] font-medium text-slate-700 text-center">
                      <span className="bg-slate-100 text-slate-700 px-2.5 py-1 rounded-full">{customer.orderCount}</span>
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
