import React, { useEffect, useState } from 'react';
import { Html5Qrcode } from 'html5-qrcode';
import { useUIStore } from '../../store/useUIStore';
import { useCartStore } from '../../store/useCartStore';
import realProducts from '../../data/realProducts.json';
import { X, RefreshCcw, Camera } from 'lucide-react';
import { useToast } from '../Toast';

export default function BarcodeScannerModal() {
  const toast = useToast();
  const { isBarcodeScannerOpen, closeBarcodeScanner } = useUIStore();
  const addToCart = useCartStore((state) => state.addToCart);
  const [errorMsg, setErrorMsg] = useState('');
  const [html5QrCode, setHtml5QrCode] = useState(null);

  useEffect(() => {
    if (isBarcodeScannerOpen) {
      const scanner = new Html5Qrcode("barcode-reader");
      setHtml5QrCode(scanner);
      
      const config = { fps: 10, qrbox: { width: 300, height: 100 } };
      
      scanner.start({ facingMode: "environment" }, config, (decodedText) => {
        // Handle scan success
        const product = realProducts.find(p => p.sku === decodedText);
        if (product) {
          addToCart(product);
          // Optional: Add a brief flash/beep effect
          closeBarcodeScanner();
        } else {
          setErrorMsg(`Không tìm thấy sản phẩm với mã: ${decodedText}`);
          setTimeout(() => setErrorMsg(''), 3000);
        }
      }, (errorMessage) => {
        // Handle scan error (ignore mostly, it fires constantly when nothing is found)
      })
      .catch((err) => {
        setErrorMsg('Lỗi truy cập Camera. Vui lòng cấp quyền.');
      });

      return () => {
        if (scanner.isScanning) {
          scanner.stop().catch(console.error);
        }
      };
    }
  }, [isBarcodeScannerOpen]);

  const handleClose = () => {
    if (html5QrCode && html5QrCode.isScanning) {
      html5QrCode.stop().then(() => {
        closeBarcodeScanner();
      }).catch(err => {
        closeBarcodeScanner();
      });
    } else {
      closeBarcodeScanner();
    }
  };

  if (!isBarcodeScannerOpen) return null;

  return (
    <div className="fixed inset-0 z-9999 flex items-center justify-center bg-black/80">
      <div className="bg-white rounded-lg shadow-2xl w-full max-w-3xl overflow-hidden flex flex-col">
        {/* Header */}
        <div className="bg-blue-600 px-4 py-3 flex justify-between items-center text-white">
          <div className="flex items-center gap-2 font-semibold">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
              <path strokeLinecap="round" strokeLinejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
            </svg>
            Quét Barcode
          </div>
          <button onClick={handleClose} className="text-white hover:text-red-200">
            <X size={20} />
          </button>
        </div>

        {/* Body (Scanner) */}
        <div className="relative bg-black flex-1 min-h-[400px] flex flex-col items-center justify-center overflow-hidden">
          <div className="absolute top-4 z-10 text-white text-sm bg-black/50 px-4 py-2 rounded-full">
            Mẹo: Xoay dọc mã nếu khó quét
          </div>
          
          {/* Scanner Container - Full Width */}
          <div className="relative w-full h-full flex items-center justify-center">
            <div id="barcode-reader" className="w-full h-full [&>video]:object-cover"></div>
            
            {/* Animated Scanning Overlay */}
            <div className="absolute inset-0 pointer-events-none">
              <div className="absolute top-1/2 left-10 right-10 md:left-20 md:right-20 h-[100px] -translate-y-1/2 border-[3px] border-[#00ff00] rounded-xs shadow-[0_0_0_9999px_rgba(0,0,0,0.6)]">
                {/* Animated scan line */}
                <div className="absolute top-0 left-0 right-0 h-[2px] bg-linear-to-r from-transparent via-[#00ff00] to-transparent animate-[scanLine_1.5s_ease-in-out_infinite]"></div>
              </div>
            </div>
          </div>
          
          {errorMsg && (
            <div className="absolute bottom-20 z-10 bg-red-500 text-white px-4 py-2 rounded-sm shadow-lg text-sm font-medium">
              {errorMsg}
            </div>
          )}

          <div className="absolute bottom-4 z-10 flex gap-2">
            <button onClick={() => toast('Đã khởi động lại camera!', 'info')} className="bg-slate-800 text-white p-2 rounded-sm hover:bg-slate-700 shadow-sm border border-slate-700">
              <RefreshCcw size={16} />
            </button>
            <button onClick={() => toast('Tính năng chụp ảnh đang được phát triển!', 'info')} className="bg-blue-600 text-white px-4 py-2 rounded-sm hover:bg-blue-700 flex items-center gap-2 text-sm font-semibold shadow-sm">
              <Camera size={16} /> Chụp ảnh
            </button>
          </div>
        </div>

        {/* Footer */}
        <div className="bg-slate-50 p-3 flex justify-end border-t border-slate-200">
          <button onClick={handleClose} className="bg-slate-600 text-white px-4 py-2 rounded-sm hover:bg-slate-700 flex items-center gap-1 text-sm font-semibold shadow-xs transition-colors">
            <X size={16} /> Đóng
          </button>
        </div>
      </div>

      <style>{`
        @keyframes scanLine {
          0% { top: 0; }
          50% { top: 100%; }
          100% { top: 0; }
        }
      `}</style>
    </div>
  );
}
