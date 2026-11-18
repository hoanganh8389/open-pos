import React, { useState } from 'react';
import { useToast } from '../../components/Toast';

export default function SettingsPage() {
  const toast = useToast();
  const [accentColor, setAccentColor] = useState('#2B5BA8');
  const [layoutMode, setLayoutMode] = useState('compact');
  const [cameraEnabled, setCameraEnabled] = useState(false);
  const [soundEnabled, setSoundEnabled] = useState(true);

  const [storePhone, setStorePhone] = useState('1900636605');
  const [storeHours, setStoreHours] = useState('8:00 - 22:00');
  const [storeName, setStoreName] = useState('THEGIOISKINFOOD');
  const [storeAddress, setStoreAddress] = useState('123 Lê Lợi, Phường Bến Thành, Quận 1, TP HCM');
  const [receiptFooter, setReceiptFooter] = useState('Cảm ơn quý khách đã mua sắm!\nHẹn gặp lại quý khách!');

  return (
    <div className="min-h-full bg-[#f8fafc] p-6 font-sans">
      <div className="flex items-center justify-between mb-4">
        <h1 className="text-xl font-bold text-[#1e40af] m-0">Cấu hình POS</h1>
      </div>

      {/* Section: Giao diện */}
      <div className="bg-white rounded-xl shadow-xs border border-slate-200 p-6 space-y-6 mb-6">
        <h2 className="text-lg font-bold text-slate-800 border-b border-slate-200 pb-2 m-0">Giao diện</h2>

        {/* Màu chủ đạo */}
        <div>
          <h3 className="text-sm font-semibold text-slate-700 mb-1.5">Màu chủ đạo</h3>
          <div className="flex items-center gap-3">
            <input
              type="color"
              value={accentColor}
              onChange={e => setAccentColor(e.target.value)}
              className="w-20 h-10 p-0 border border-slate-200 rounded-sm cursor-pointer"
            />
            <button
              className="px-3 py-2 text-sm font-medium text-slate-700 border border-slate-300 rounded-lg hover:bg-slate-50 transition-colors"
              onClick={() => setAccentColor('#2B5BA8')}
            >
              Màu mặc định
            </button>
          </div>
        </div>

        {/* Layout POS */}
        <div>
          <h3 className="text-sm font-semibold text-slate-700 mb-1.5">Layout POS</h3>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            <label className={`flex items-start gap-3 rounded-lg border px-4 py-3 cursor-pointer hover:bg-slate-50 ${layoutMode === 'compact' ? 'border-blue-300 bg-blue-50' : 'border-slate-200'}`}>
              <input type="radio" name="layout" value="compact" checked={layoutMode === 'compact'} onChange={() => setLayoutMode('compact')} className="mt-1" />
              <div>
                <div className="text-sm font-semibold text-slate-800">Layout mới</div>
                <div className="text-xs text-slate-500">Giao diện 3 hàng, bảng Excel compact.</div>
              </div>
            </label>
            <label className={`flex items-start gap-3 rounded-lg border px-4 py-3 cursor-pointer hover:bg-slate-50 ${layoutMode === 'classic' ? 'border-blue-300 bg-blue-50' : 'border-slate-200'}`}>
              <input type="radio" name="layout" value="classic" checked={layoutMode === 'classic'} onChange={() => setLayoutMode('classic')} className="mt-1" />
              <div>
                <div className="text-sm font-semibold text-slate-800">Layout cũ</div>
                <div className="text-xs text-slate-500">Giao diện 3 cột truyền thống.</div>
              </div>
            </label>
          </div>
        </div>

        {/* Quét camera */}
        <div className="flex items-center justify-between">
          <div>
            <h3 className="text-sm font-semibold text-slate-700 m-0">Quét camera</h3>
            <p className="text-sm text-slate-500 m-0">Cho phép mở camera quét barcode</p>
          </div>
          <label className="inline-flex items-center cursor-pointer">
            <input type="checkbox" className="sr-only" checked={cameraEnabled} onChange={() => setCameraEnabled(!cameraEnabled)} />
            <span className={`w-11 h-6 rounded-full relative transition-colors ${cameraEnabled ? 'bg-blue-600' : 'bg-slate-200'}`}>
              <span className={`absolute top-1 w-4 h-4 bg-white rounded-full transition-transform ${cameraEnabled ? 'left-6' : 'left-1'}`}></span>
            </span>
          </label>
        </div>

        {/* Âm thanh */}
        <div className="flex items-center justify-between">
          <div>
            <h3 className="text-sm font-semibold text-slate-700 m-0">Âm thanh quét</h3>
            <p className="text-sm text-slate-500 m-0">Phát âm thanh "tít" khi quét barcode thành công</p>
          </div>
          <label className="inline-flex items-center cursor-pointer">
            <input type="checkbox" className="sr-only" checked={soundEnabled} onChange={() => setSoundEnabled(!soundEnabled)} />
            <span className={`w-11 h-6 rounded-full relative transition-colors ${soundEnabled ? 'bg-blue-600' : 'bg-slate-200'}`}>
              <span className={`absolute top-1 w-4 h-4 bg-white rounded-full transition-transform ${soundEnabled ? 'left-6' : 'left-1'}`}></span>
            </span>
          </label>
        </div>
      </div>

      {/* Section: Cấu hình hóa đơn */}
      <div className="bg-white rounded-xl shadow-xs border border-slate-200 p-6 space-y-6 mb-6">
        <h2 className="text-lg font-bold text-slate-800 border-b border-slate-200 pb-2 m-0">Cấu hình hóa đơn</h2>

        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <h3 className="text-sm font-semibold text-slate-700 mb-1.5">Số điện thoại cửa hàng</h3>
            <input type="text" value={storePhone} onChange={e => setStorePhone(e.target.value)}
              className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-hidden" placeholder="VD: 1900636605" />
          </div>
          <div>
            <h3 className="text-sm font-semibold text-slate-700 mb-1.5">Giờ mở cửa</h3>
            <input type="text" value={storeHours} onChange={e => setStoreHours(e.target.value)}
              className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-hidden" placeholder="VD: 8:00 - 22:00" />
          </div>
          <div>
            <h3 className="text-sm font-semibold text-slate-700 mb-1.5">Tên cửa hàng trên hóa đơn</h3>
            <input type="text" value={storeName} onChange={e => setStoreName(e.target.value)}
              className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-hidden" />
          </div>
          <div>
            <h3 className="text-sm font-semibold text-slate-700 mb-1.5">Địa chỉ cửa hàng</h3>
            <input type="text" value={storeAddress} onChange={e => setStoreAddress(e.target.value)}
              className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-hidden" />
          </div>
        </div>

        <div>
          <h3 className="text-sm font-semibold text-slate-700 mb-1.5">Câu chào cuối Bill</h3>
          <textarea rows="3" value={receiptFooter} onChange={e => setReceiptFooter(e.target.value)}
            className="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-hidden" />
        </div>
      </div>

      <div className="flex justify-end">
        <button onClick={() => toast('Đã lưu cấu hình thành công!', 'success')} className="px-6 py-2.5 bg-[#2563eb] text-white text-sm font-bold rounded-lg hover:bg-[#1d4ed8] transition-colors shadow-xs">
          Lưu cấu hình
        </button>
      </div>
    </div>
  );
}
