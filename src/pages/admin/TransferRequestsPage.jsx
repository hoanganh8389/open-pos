import React, { useState, useEffect, useRef } from 'react';
import dbProducts from '../../data/realProducts.json';

export default function TransferRequestsPage() {
  const [currentView, setCurrentView] = useState('list'); // 'list' | 'create'
  
  // Mock requests history based on the screenshot
  const [requests, setRequests] = useState([
    {
      id: 1,
      code: 'PCSH-260806-FNQN1',
      status: 'pending',
      statusLabel: 'Chờ duyệt',
      fromShop: 'Trang quản trị POS',
      toShop: 'Cửa hàng trải nghiệm',
      linesCount: 1,
      totalQty: 1,
      date: '06/08/2026 (10:44:14)'
    }
  ]);

  const [receiveShop, setReceiveShop] = useState('');
  const [note, setNote] = useState('');
  
  // Search state
  const [searchQuery, setSearchQuery] = useState('');
  const [searchResults, setSearchResults] = useState([]);
  const [showDropdown, setShowDropdown] = useState(false);
  const searchRef = useRef(null);
  
  // Items state
  const [transferItems, setTransferItems] = useState([]);
  
  // Alert state
  const [alert, setAlert] = useState(null); // { type: 'success' | 'error', message: '' }

  const mockShops = [
    { id: 1, name: 'Cửa hàng trải nghiệm' },
    { id: 2, name: 'CH Quận 1' },
    { id: 3, name: 'CH Quận 3' },
    { id: 4, name: 'Kho Tổng (TP HCM)' },
  ];

  // Handle outside click to close dropdown
  useEffect(() => {
    const handleClickOutside = (event) => {
      if (searchRef.current && !searchRef.current.contains(event.target)) {
        setShowDropdown(false);
      }
    };
    document.addEventListener('mousedown', handleClickOutside);
    return () => document.removeEventListener('mousedown', handleClickOutside);
  }, []);

  const handleSearch = (e) => {
    const query = e.target.value;
    setSearchQuery(query);
    
    if (query.trim() === '') {
      setSearchResults([]);
      setShowDropdown(false);
      return;
    }

    const results = dbProducts.filter(p => 
      (p.name && p.name.toLowerCase().includes(query.toLowerCase())) || 
      (p.sku && p.sku.toLowerCase().includes(query.toLowerCase()))
    ).slice(0, 5); // Limit to 5 results
    
    setSearchResults(results);
    setShowDropdown(true);
  };

  const handleSelectProduct = (product) => {
    setTransferItems(prev => {
      const existing = prev.find(item => item.product.id === product.id);
      if (existing) {
        return prev.map(item => 
          item.product.id === product.id 
            ? { ...item, quantity: item.quantity + 1 }
            : item
        );
      }
      return [...prev, { product, quantity: 1 }];
    });
    setSearchQuery('');
    setSearchResults([]);
    setShowDropdown(false);
    setAlert(null); // Clear any previous alerts
  };

  const handleUpdateQuantity = (id, newQty) => {
    const qty = parseInt(newQty) || 0;
    if (qty < 1) return;
    setTransferItems(prev => 
      prev.map(item => item.product.id === id ? { ...item, quantity: qty } : item)
    );
  };

  const handleRemoveItem = (id) => {
    setTransferItems(prev => prev.filter(item => item.product.id !== id));
  };

  const handleSubmit = () => {
    if (transferItems.length === 0) {
      setAlert({ type: 'error', message: 'Vui lòng thêm ít nhất 1 sản phẩm hợp lệ.' });
      return;
    }
    if (!receiveShop) {
      setAlert({ type: 'error', message: 'Vui lòng chọn shop nhận.' });
      return;
    }

    // Create new request record
    const selectedShop = mockShops.find(s => s.id.toString() === receiveShop);
    const totalQty = transferItems.reduce((sum, item) => sum + item.quantity, 0);
    
    // Generate a realistic dynamic code (e.g. PCSH-DDMMYY-XXXX)
    const now = new Date();
    const day = String(now.getDate()).padStart(2, '0');
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const year = String(now.getFullYear()).slice(-2);
    const randomCode = Math.random().toString(36).substring(2, 6).toUpperCase();
    
    const newRequest = {
      id: Date.now(),
      code: `PCSH-${day}${month}${year}-${randomCode}`,
      status: 'pending',
      statusLabel: 'Chờ duyệt',
      fromShop: 'Trang quản trị POS',
      toShop: selectedShop ? selectedShop.name : 'Unknown',
      linesCount: transferItems.length,
      totalQty: totalQty,
      date: now.toLocaleString('vi-VN')
    };

    setRequests(prev => [newRequest, ...prev]);

    // Reset form
    setTransferItems([]);
    setReceiveShop('');
    setNote('');
    
    // Switch to list view and show success
    setCurrentView('list');
    setAlert({ type: 'success', message: 'Tạo phiếu đề nghị điều chuyển thành công!' });
    
    // Auto hide success message
    setTimeout(() => {
      setAlert(null);
    }, 3000);
  };

  const formatCurrency = (amount) => {
    return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(amount);
  };

  const renderListView = () => {
    return (
      <div className="min-h-full bg-[#f8fafc] p-6 font-sans relative">
        <div className="flex items-center justify-between mb-4">
          <h1 className="text-xl font-bold text-[#0f172a] m-0">Danh sách phiếu chuyển hàng</h1>
          <button 
            onClick={() => setCurrentView('create')}
            className="px-4 py-2 rounded-md text-white text-sm font-medium bg-[#0f172a] hover:bg-slate-800 transition-colors"
          >
            + Tạo phiếu mới
          </button>
        </div>

        <div className="bg-white rounded-xl shadow-xs border border-slate-200">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="text-left text-slate-500 border-b border-slate-200">
                  <th className="py-3 px-4 font-semibold">Mã phiếu</th>
                  <th className="py-3 px-4 font-semibold">Trạng thái</th>
                  <th className="py-3 px-4 font-semibold">Shop gửi</th>
                  <th className="py-3 px-4 font-semibold">Shop nhận</th>
                  <th className="py-3 px-4 font-semibold">SL dòng</th>
                  <th className="py-3 px-4 font-semibold">Tổng SL</th>
                  <th className="py-3 px-4 font-semibold">Ngày tạo</th>
                </tr>
              </thead>
              <tbody>
                {requests.length === 0 ? (
                  <tr>
                    <td colSpan="7" className="text-center text-slate-400 py-8">
                      Chưa có phiếu chuyển hàng nào.
                    </td>
                  </tr>
                ) : (
                  requests.map((req) => (
                    <tr key={req.id} className="border-b border-slate-100 hover:bg-slate-50/50">
                      <td className="py-3 px-4 text-slate-700">{req.code}</td>
                      <td className="py-3 px-4">
                        <span className={`inline-block px-2.5 py-1 text-[11px] font-medium rounded-full ${req.status === 'pending' ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700'}`}>
                          {req.statusLabel}
                        </span>
                      </td>
                      <td className="py-3 px-4 text-slate-500">{req.fromShop}</td>
                      <td className="py-3 px-4 text-slate-500">{req.toShop}</td>
                      <td className="py-3 px-4 text-slate-500">{req.linesCount}</td>
                      <td className="py-3 px-4 text-slate-500">{req.totalQty}</td>
                      <td className="py-3 px-4 text-slate-500">{req.date}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        </div>

        {/* Toast Notification */}
        {alert && (
          <div className={`fixed bottom-6 right-6 px-4 py-3 rounded-lg shadow-lg text-sm font-medium text-white flex items-center gap-2 animate-in slide-in-from-bottom-5 ${alert.type === 'error' ? 'bg-red-500' : 'bg-emerald-500'} z-9999`}>
            <span>{alert.message}</span>
          </div>
        )}
      </div>
    );
  };

  const renderCreateView = () => {
    return (
      <div className="min-h-full bg-[#f8fafc] p-6 font-sans relative">
        <div className="flex items-center justify-between mb-4">
          <h1 className="text-xl font-bold text-[#0f172a] m-0">Tạo phiếu đề nghị điều chuyển</h1>
          <span 
            onClick={() => setCurrentView('list')}
            className="text-sm text-slate-500 hover:text-slate-700 cursor-pointer transition-colors underline underline-offset-2"
          >
            ← Danh sách phiếu
          </span>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
          {/* Form */}
          <div className="lg:col-span-2 bg-white rounded-xl shadow-xs border border-slate-200 p-4">
            <h2 className="text-sm font-semibold text-slate-700 mb-3">Thông tin phiếu</h2>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
              <div>
                <label className="text-xs text-slate-600">Shop gửi</label>
                <input type="text" className="w-full mt-1 border border-slate-200 rounded-lg px-3 py-2 text-sm bg-slate-50" readOnly value="Trang quản trị POS" />
              </div>
              <div>
                <label className="text-xs text-slate-600">Shop nhận</label>
                <select value={receiveShop} onChange={e => { setReceiveShop(e.target.value); setAlert(null); }}
                  className="w-full mt-1 border border-slate-200 rounded-lg px-3 py-2 text-sm outline-hidden focus:border-[#2563eb]">
                  <option value="">-- Chọn shop nhận --</option>
                  {mockShops.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                </select>
              </div>
              <div className="md:col-span-2">
                <label className="text-xs text-slate-600">Ghi chú phiếu</label>
                <textarea 
                  rows="2" 
                  value={note}
                  onChange={e => setNote(e.target.value)}
                  className="w-full mt-1 border border-slate-200 rounded-lg px-3 py-2 text-sm outline-hidden focus:border-[#2563eb]" 
                  placeholder="Ghi chú bổ sung (nếu có)" 
                />
              </div>
            </div>
          </div>

          {/* Search */}
          <div className="bg-white rounded-xl shadow-xs border border-slate-200 p-4" ref={searchRef}>
            <h2 className="text-sm font-semibold text-slate-700 mb-3">Tìm sản phẩm</h2>
            <div className="relative">
              <input 
                type="text" 
                value={searchQuery}
                onChange={handleSearch}
                onFocus={() => { if (searchResults.length > 0) setShowDropdown(true); }}
                className="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm outline-hidden focus:border-[#2563eb]"
                placeholder="Nhập SKU hoặc tên sản phẩm..." 
              />
              
              {/* Search Dropdown */}
              {showDropdown && searchResults.length > 0 && (
                <div className="absolute z-10 w-full mt-1 bg-white border border-slate-200 rounded-lg shadow-lg overflow-hidden">
                  {searchResults.map((product) => (
                    <div 
                      key={product.id}
                      onClick={() => handleSelectProduct(product)}
                      className="px-3 py-2 hover:bg-slate-50 cursor-pointer border-b border-slate-100 last:border-0"
                    >
                      <div className="font-medium text-sm text-slate-700">{product.name}</div>
                      <div className="text-xs text-slate-500 mt-0.5">SKU: {product.sku} | Tồn: {product.stock}</div>
                    </div>
                  ))}
                </div>
              )}
              {showDropdown && searchQuery && searchResults.length === 0 && (
                <div className="absolute z-10 w-full mt-1 bg-white border border-slate-200 rounded-lg shadow-lg p-3 text-sm text-slate-500 text-center">
                  Không tìm thấy sản phẩm
                </div>
              )}
            </div>
            <p className="text-xs text-slate-500 mt-2">Mẹo: nhập từ khóa để chọn nhanh sản phẩm vào phiếu.</p>
          </div>
        </div>

        {/* Items Table */}
        <div className="bg-white rounded-xl shadow-xs border border-slate-200 p-4">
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
                  <th className="py-2 w-16 text-center">Xóa</th>
                </tr>
              </thead>
              <tbody>
                {transferItems.length === 0 ? (
                  <tr>
                    <td colSpan="8" className="text-center text-slate-400 py-6">
                      Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.
                    </td>
                  </tr>
                ) : (
                  transferItems.map((item, index) => (
                    <tr key={item.product.id} className="border-b border-slate-50 hover:bg-slate-50/50">
                      <td className="py-3 pr-2 text-slate-500">{index + 1}</td>
                      <td className="py-3 pr-2 font-medium text-slate-700">{item.product.sku}</td>
                      <td className="py-3 pr-2 text-slate-700">{item.product.name}</td>
                      <td className="py-3 pr-2 text-slate-600">{item.product.unitName}</td>
                      <td className="py-3 pr-2">
                        <input 
                          type="number" 
                          min="1"
                          value={item.quantity}
                          onChange={(e) => handleUpdateQuantity(item.product.id, e.target.value)}
                          className="w-16 border border-slate-200 rounded-sm px-2 py-1 text-sm outline-hidden focus:border-[#2563eb]"
                        />
                      </td>
                      <td className="py-3 pr-2 text-slate-600">{formatCurrency(item.product.retailPrice)}</td>
                      <td className="py-3 pr-2 font-medium text-[#2563eb]">{formatCurrency(item.product.retailPrice * item.quantity)}</td>
                      <td className="py-3 text-center">
                        <button 
                          onClick={() => handleRemoveItem(item.product.id)}
                          className="text-red-400 hover:text-red-600 transition-colors"
                          title="Xóa sản phẩm"
                        >
                          ✕
                        </button>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>

          <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-slate-100 mt-3">
            <div className="text-sm text-slate-600">Tổng số dòng: <strong>{transferItems.length}</strong></div>
            <button 
              onClick={handleSubmit}
              className="px-5 py-2.5 rounded-lg text-white text-sm font-medium bg-[#0f172a] hover:bg-slate-800 shadow-xs transition-colors"
            >
              Tạo phiếu đề nghị điều chuyển
            </button>
          </div>
        </div>

        {/* Toast Notification */}
        {alert && (
          <div className={`fixed bottom-6 right-6 px-4 py-3 rounded-lg shadow-lg text-sm font-medium text-white flex items-center gap-2 animate-in slide-in-from-bottom-5 ${alert.type === 'error' ? 'bg-red-500' : 'bg-emerald-500'} z-9999`}>
            <span>{alert.message}</span>
          </div>
        )}
      </div>
    );
  };

  return currentView === 'list' ? renderListView() : renderCreateView();
}
