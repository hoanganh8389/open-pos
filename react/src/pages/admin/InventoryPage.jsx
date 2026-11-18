import React, { useState } from 'react';
import { mockProducts } from '../../data/mockProducts';
import { Search } from 'lucide-react';
import { useToast } from '../../components/Toast';
import { exportTableToExcel } from '../../utils/export';

export default function InventoryPage() {
  const toast = useToast();
  const [searchTerm, setSearchTerm] = useState('');
  
  const filteredProducts = mockProducts.filter(p => 
    p.name.toLowerCase().includes(searchTerm.toLowerCase()) || 
    p.sku.toLowerCase().includes(searchTerm.toLowerCase())
  );

  return (
    <div className="min-h-full bg-[#f8fafc] p-6 font-sans">
      <div className="flex items-center justify-between mb-6">
        <h1 className="text-xl font-bold text-[#1e40af] m-0">Theo dõi sản phẩm</h1>
        <button onClick={() => { 
          if(exportTableToExcel('inventory-table', 'TonKho')) toast('Xuất file Excel thành công!', 'success');
          else toast('Không có dữ liệu để xuất!', 'error');
        }} className="px-4 py-2 bg-[#2563eb] text-white text-[14px] font-medium rounded-md hover:bg-[#1d4ed8] transition-colors shadow-xs">
          Xuất Excel
        </button>
      </div>

      {/* Date Filter Box */}
      <div className="bg-white rounded-lg border border-slate-200 shadow-xs p-5 mb-5">
        <div className="flex items-end gap-4">
          <div className="w-[300px]">
            <label className="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">BỘ LỌC HSD</label>
            <select className="w-full h-[42px] px-3 border border-slate-200 rounded-md focus:border-[#2563eb] focus:ring-1 focus:ring-[#2563eb] outline-hidden text-[13px] text-slate-700 bg-white">
              <option>Tất cả</option>
              <option>Sắp hết hạn</option>
              <option>Đã hết hạn</option>
            </select>
          </div>
          <button onClick={() => toast('Đã làm mới dữ liệu sản phẩm!', 'success')} className="flex-1 max-w-[300px] h-[42px] bg-[#2563eb] text-white text-[14px] font-medium rounded-md hover:bg-[#1d4ed8] transition-colors shadow-xs">
            Làm mới ngay
          </button>
          <button onClick={() => { setSearchTerm(''); toast('Đã xóa bộ lọc cột!', 'info'); }} className="flex-1 max-w-[300px] h-[42px] bg-white border border-slate-200 text-slate-600 text-[14px] font-medium rounded-md hover:bg-slate-50 transition-colors shadow-xs">
            Xóa bộ lọc cột
          </button>
        </div>
      </div>

      {/* Stats Section & Table */}
      <div className="bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden">
        
        <div className="p-5 border-b border-slate-100">
          <h2 className="text-[16px] font-bold text-slate-800 m-0 mb-2">Thống kê sản phẩm theo hạn dùng</h2>
          <div className="flex items-center gap-4 text-[12px] text-slate-500">
            <span>Cập nhật lúc 17:23 - 31/7/2026</span>
            <span>Tổng SKU: 11</span>
            <span>Có theo dõi: 0</span>
            <span className="bg-slate-100 px-2 py-0.5 rounded-sm">Không theo dõi: 11</span>
            <span>Tổng hàng: 16.050</span>
          </div>
        </div>

        {/* Toolbar */}
        <div className="p-4 border-b border-slate-100 flex items-center justify-between">
          <div className="flex items-center gap-3 text-[13px] text-slate-600">
            <span className="font-medium">1 - {filteredProducts.length}</span> <span className="text-slate-400">/ {filteredProducts.length} sản phẩm</span>
            <span className="text-[11px] font-bold text-slate-400 uppercase tracking-wider ml-4">HIỂN THỊ</span>
            <select className="h-8 px-2 border border-slate-200 rounded-sm text-[13px] outline-hidden focus:border-[#2563eb] bg-white">
              <option>100 dòng</option>
            </select>
            <div className="flex ml-2">
              <button onClick={() => toast('Tính năng phân trang đang được cập nhật!', 'info')} className="px-3 py-1 border border-slate-200 rounded-l text-slate-600 hover:bg-slate-100 bg-white text-[13px] transition-colors">Trước</button>
              <button onClick={() => toast('Tính năng phân trang đang được cập nhật!', 'info')} className="px-3 py-1 border-y border-r border-slate-200 rounded-r text-slate-600 hover:bg-slate-100 bg-white text-[13px] transition-colors">Sau</button>
            </div>
          </div>
        </div>

        {/* Table */}
        <div className="overflow-x-auto p-3">
          <table id="inventory-table" className="w-full text-left border-collapse min-w-[1000px]">
            <thead>
              <tr>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-600 border-b-0 w-[5%]">#</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-600 border-b-0 w-[15%]">SKU</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-600 border-b-0 w-[35%]">Sản phẩm</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-600 border-b-0 w-[12%]">Giá</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-600 border-b-0 w-[12%]">SL</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-600 border-b-0 w-[10%]">Tồn max</th>
                <th className="pt-3 pb-2 px-3 text-[12px] font-bold text-slate-600 border-b-0 w-[11%]">HSD</th>
              </tr>
              {/* Filter Row */}
              <tr>
                <td className="px-2 pb-4 border-b border-slate-100"></td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc SKU" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc tên sản phẩm" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc giá bán" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc số lượng" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc tồn max" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
                <td className="px-2 pb-4 border-b border-slate-100">
                  <input type="text" placeholder="Lọc HSD" className="w-full px-2 py-1.5 border border-slate-200 rounded-md text-[11px] outline-hidden focus:border-[#2563eb] bg-slate-50" />
                </td>
              </tr>
            </thead>
            <tbody>
              {filteredProducts.length === 0 ? (
                <tr>
                  <td colSpan="7" className="py-12 text-center text-[13px] text-slate-500">
                    Không tìm thấy sản phẩm nào.
                  </td>
                </tr>
              ) : (
                filteredProducts.map((product, index) => {
                  return (
                    <tr key={product.id} className="hover:bg-slate-50 border-b border-slate-100 last:border-0 transition-colors cursor-pointer">
                      <td className="py-3 px-3 text-[13px] text-slate-600 text-center">{index + 1}</td>
                      <td className="py-3 px-3 text-[13px] text-slate-600">{product.sku}</td>
                      <td className="py-3 px-3 text-[13px] font-medium text-slate-700">{product.name}</td>
                      <td className="py-3 px-3 text-[13px] text-slate-600">
                        {product.retailPrice ? product.retailPrice.toLocaleString('vi-VN') + ' đ' : '0 đ'}
                      </td>
                      <td className="py-3 px-3 text-[13px] text-slate-700 flex items-center gap-2">
                        {product.stock}
                        <button onClick={() => toast(`Xem chi tiết tồn kho: ${product.name}`, 'info')} className="p-1 border border-slate-200 rounded-sm hover:bg-slate-100 transition-colors bg-white">
                          <Search className="w-3 h-3 text-slate-600" />
                        </button>
                      </td>
                      <td className="py-3 px-3 text-[13px] text-slate-600">0</td>
                      <td className="py-3 px-3 text-[13px]">
                        <span className="bg-emerald-50 text-emerald-600 px-2 py-1 rounded-sm text-[11px] font-medium">Không HSD</span>
                      </td>
                    </tr>
                  )
                })
              )}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}
