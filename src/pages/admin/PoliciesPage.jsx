import React, { useState } from 'react';
import { Search } from 'lucide-react';
import { useToast } from '../../components/Toast';

export default function PoliciesPage() {
  const toast = useToast();
  const [searchTerm, setSearchTerm] = useState('');

  const mockPolicies = {
    not_direct: [
      { code: 'KM-2026-001', name: 'Giảm 15% khi mua combo sữa + tã', start: '01/07/2026', end: '31/07/2026', type: 'combo_discount', gifts: [], conditions: 'Áp dụng cho đơn hàng có cả 2 nhóm: Sữa bột + Tã quần' },
    ],
    global: [
      { code: 'KM-2026-002', name: 'Mua 2 tặng 1 sữa chua Vinamilk', start: '15/07/2026', end: '15/08/2026', type: 'buy_x_get_y', gifts: ['Sữa chua Vinamilk Không Đường 100g'], conditions: 'Mua từ 2 hộp sữa chua Vinamilk bất kỳ' },
      { code: 'KM-2026-005', name: 'Giảm 10% toàn bộ sản phẩm chăm sóc da', start: '01/07/2026', end: 'Không giới hạn', type: 'percent_discount', gifts: [], conditions: 'Áp dụng cho danh mục Chăm sóc da' },
    ],
    product_specific: [
      { code: 'KM-2026-003', name: 'Tặng gấu bông khi mua Ensure Gold 850g', start: '20/07/2026', end: '30/08/2026', type: 'gift_with_purchase', gifts: ['Gấu bông nhỏ logo Ensure'], conditions: 'Mua từ 1 hộp Ensure Gold 850g' },
      { code: 'KM-2026-004', name: 'Giá đặc biệt cho Bimbosan 1400g', start: '01/07/2026', end: '31/07/2026', type: 'special_price', gifts: [], conditions: 'Giá đặc biệt 399.000đ (giá gốc 450.000đ)' },
    ],
  };

  const counts = {
    not_direct: mockPolicies.not_direct.length,
    global: mockPolicies.global.length,
    product_specific: mockPolicies.product_specific.length,
  };

  const renderPolicyCard = (policy) => (
    <div key={policy.code} className="bg-white rounded-xl border border-slate-200 shadow-xs p-4 hover:border-indigo-300 transition-colors cursor-pointer">
      <div className="flex items-start justify-between mb-2">
        <span className="text-xs font-semibold text-indigo-600">{policy.code}</span>
        <span className="text-[10px] uppercase font-bold tracking-wide text-slate-400 bg-slate-100 px-2 py-0.5 rounded-sm">{policy.type.replace(/_/g, ' ')}</span>
      </div>
      <h3 className="text-sm font-bold text-slate-800 mb-2">{policy.name}</h3>
      <p className="text-xs text-slate-500 mb-2">{policy.conditions}</p>
      {policy.gifts.length > 0 && (
        <div className="text-xs text-pink-600 bg-pink-50 border border-pink-100 rounded-sm px-2 py-1 mb-2">
          🎁 Quà tặng: {policy.gifts.join(', ')}
        </div>
      )}
      <div className="text-[11px] text-slate-400 pt-2 border-t border-slate-100">
        {policy.start} → {policy.end}
      </div>
    </div>
  );

  return (
    <div className="min-h-full bg-[#f8fafc] p-6 font-sans">
      <div className="flex items-center justify-between mb-4">
        <div>
          <h1 className="text-xl font-bold text-[#1e40af] m-0">Chính sách bán hàng</h1>
          <p className="text-sm text-slate-500 mt-1 mb-0">Tổng hợp các chính sách KM đang hoạt động theo cửa hàng hiện tại.</p>
        </div>
        <button onClick={() => toast('Đã làm mới danh sách chính sách!', 'success')} className="px-4 py-2 bg-white border border-slate-200 text-slate-700 text-sm font-medium rounded-md hover:bg-slate-50 transition-colors shadow-xs">
          Làm mới
        </button>
      </div>

      {/* Search */}
      <div className="bg-white rounded-xl border border-slate-200 shadow-xs p-4 mb-4">
        <div className="relative">
          <input
            type="text"
            placeholder="Tìm theo tên chính sách, tên quà, tên sản phẩm, SKU..."
            value={searchTerm}
            onChange={e => setSearchTerm(e.target.value)}
            className="w-full h-11 pl-4 pr-24 border border-slate-200 rounded-lg text-sm outline-hidden focus:border-[#2563eb]"
          />
          <div className="absolute inset-y-0 right-2 flex items-center gap-2">
            <button className="px-3 py-1.5 text-xs font-medium border border-slate-200 rounded-md text-slate-600 hover:bg-slate-50" onClick={() => setSearchTerm('')}>Xóa</button>
            <button onClick={() => toast('Đã áp dụng bộ lọc tìm kiếm!', 'success')} className="px-3 py-1.5 text-xs font-medium bg-[#2563eb] text-white rounded-md hover:bg-[#1d4ed8]">Tìm</button>
          </div>
        </div>
      </div>

      {/* Stats */}
      <div className="grid grid-cols-3 gap-3 mb-4">
        <div className="bg-white rounded-xl border border-slate-200 shadow-xs py-4 px-4">
          <div className="text-xs text-slate-500 mb-1">Chưa áp dụng trực tiếp</div>
          <div className="text-2xl font-bold text-amber-600">{counts.not_direct}</div>
        </div>
        <div className="bg-white rounded-xl border border-slate-200 shadow-xs py-4 px-4">
          <div className="text-xs text-slate-500 mb-1">Áp dụng toàn hệ thống</div>
          <div className="text-2xl font-bold text-cyan-600">{counts.global}</div>
        </div>
        <div className="bg-white rounded-xl border border-slate-200 shadow-xs py-4 px-4">
          <div className="text-xs text-slate-500 mb-1">Áp dụng cho sản phẩm cụ thể</div>
          <div className="text-2xl font-bold text-indigo-600">{counts.product_specific}</div>
        </div>
      </div>

      {/* Groups */}
      <div className="space-y-5">
        <section>
          <h2 className="text-base font-bold text-[#1e40af] mb-3">Chưa áp dụng trực tiếp với cửa hàng</h2>
          <div className="grid grid-cols-1 xl:grid-cols-2 gap-3">
            {mockPolicies.not_direct.map(renderPolicyCard)}
          </div>
        </section>
        <section>
          <h2 className="text-base font-bold text-[#1e40af] mb-3">Áp dụng cho toàn hệ thống</h2>
          <div className="grid grid-cols-1 xl:grid-cols-2 gap-3">
            {mockPolicies.global.map(renderPolicyCard)}
          </div>
        </section>
        <section>
          <h2 className="text-base font-bold text-[#1e40af] mb-3">Áp dụng cho sản phẩm cụ thể</h2>
          <div className="grid grid-cols-1 xl:grid-cols-2 gap-3">
            {mockPolicies.product_specific.map(renderPolicyCard)}
          </div>
        </section>
      </div>
    </div>
  );
}
