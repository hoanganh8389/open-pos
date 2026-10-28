import React, { useState, useEffect, useRef } from 'react';
import { useCartStore } from '../../store/useCartStore';
import realProducts from '../../data/realProducts.json';

export default function ProductSearchDropdown({ keyword, setKeyword }) {
  const [results, setResults] = useState([]);
  const [isOpen, setIsOpen] = useState(false);
  const dropdownRef = useRef(null);
  const addToCart = useCartStore((state) => state.addToCart);

  useEffect(() => {
    if (keyword.length >= 2) {
      const lowerKeyword = keyword.toLowerCase();
      // Only show first 50 results to prevent massive rendering lag
      const filtered = realProducts.filter(p => 
        (p.name && p.name.toLowerCase().includes(lowerKeyword)) || 
        (p.sku && p.sku.toLowerCase().includes(lowerKeyword))
      ).slice(0, 50);
      setResults(filtered);
      setIsOpen(true);
    } else {
      setResults([]);
      setIsOpen(false);
    }
  }, [keyword]);

  // Close dropdown when clicking outside
  useEffect(() => {
    function handleClickOutside(event) {
      if (dropdownRef.current && !dropdownRef.current.contains(event.target)) {
        setIsOpen(false);
      }
    }
    document.addEventListener("mousedown", handleClickOutside);
    return () => document.removeEventListener("mousedown", handleClickOutside);
  }, []);

  const handleSelect = (product) => {
    addToCart(product);
    setKeyword('');
    setIsOpen(false);
  };

  if (!isOpen) return null;

  return (
    <div ref={dropdownRef} className="absolute left-0 top-full mt-1 w-[800px] bg-white rounded-md shadow-2xl border border-slate-300 z-50 overflow-hidden">
      {results.length > 0 ? (
        <div className="max-h-[400px] overflow-y-auto">
          <table className="w-full text-left text-[13px] border-collapse">
            <thead className="sticky top-0 bg-[#e8eff5] font-semibold text-[#1e293b] shadow-xs z-10 border-b border-[#cbd5e1]">
              <tr>
                <th className="py-2 px-3 text-center border-r border-[#cbd5e1] w-12">STT</th>
                <th className="py-2 px-3 border-r border-[#cbd5e1] w-32">SKU</th>
                <th className="py-2 px-3 border-r border-[#cbd5e1]">Tên SP</th>
                <th className="py-2 px-3 text-center border-r border-[#cbd5e1] w-20">Đơn vị</th>
                <th className="py-2 px-3 text-right border-r border-[#cbd5e1] w-20">Tồn</th>
                <th className="py-2 px-3 text-right w-28">Đơn giá</th>
              </tr>
            </thead>
            <tbody>
              {results.map((product, idx) => (
                <tr 
                  key={product.id || idx} 
                  className="border-b border-[#e2e8f0] hover:bg-blue-50 cursor-pointer transition-colors bg-white text-[#334155]"
                  onClick={() => handleSelect(product)}
                >
                  <td className="py-2 px-3 text-center text-[#64748b] border-r border-[#e2e8f0]">{idx + 1}</td>
                  <td className="py-2 px-3 text-[#64748b] border-r border-[#e2e8f0]">{product.sku}</td>
                  <td className="py-2 px-3 border-r border-[#e2e8f0]">{product.name}</td>
                  <td className="py-2 px-3 text-center text-[#64748b] border-r border-[#e2e8f0]">{product.unitName}</td>
                  <td className={`py-2 px-3 text-right border-r border-[#e2e8f0] font-medium ${(!product.stock || product.stock <= 0) ? 'text-red-500' : 'text-[#334155]'}`}>
                    {product.stock || 0}
                  </td>
                  <td className="py-2 px-3 text-right font-medium">
                    {product.retailPrice ? product.retailPrice.toLocaleString('vi-VN') : '0'}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <div className="p-4 text-center text-sm text-slate-500 bg-white">
          Không tìm thấy sản phẩm.
        </div>
      )}
    </div>
  );
}
