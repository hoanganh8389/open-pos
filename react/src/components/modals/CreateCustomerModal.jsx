import React, { useState, useEffect } from 'react';
import { useUIStore } from '../../store/useUIStore';
import { useCartStore } from '../../store/useCartStore';
import { mockCustomers } from '../../data/mockCustomers';
import { X } from 'lucide-react';

export default function CreateCustomerModal() {
  const { isCreateCustomerModalOpen, closeCreateCustomerModal, createCustomerInitialPhone } = useUIStore();
  const setCustomer = useCartStore((state) => state.setCustomer);
  
  const [formData, setFormData] = useState({
    phone: '',
    name: '',
    dob: '',
    address: '',
    email: '',
    mst: '',
    note: ''
  });

  useEffect(() => {
    if (isCreateCustomerModalOpen) {
      setFormData(prev => ({ ...prev, phone: createCustomerInitialPhone }));
    }
  }, [isCreateCustomerModalOpen, createCustomerInitialPhone]);

  if (!isCreateCustomerModalOpen) return null;

  const handleChange = (e) => {
    const { name, value } = e.target;
    setFormData(prev => ({ ...prev, [name]: value }));
  };

  const handleClose = () => {
    setFormData({
      phone: '',
      name: '',
      dob: '',
      address: '',
      email: '',
      mst: '',
      note: ''
    });
    closeCreateCustomerModal();
  };

  const handleSave = () => {
    if (!formData.phone || !formData.name) return;

    // Create a new mock customer
    const newCustomer = {
      id: mockCustomers.length + 1, // Simple ID generation
      name: formData.name,
      phone: formData.phone,
      address: formData.address,
      email: formData.email,
      mst: formData.mst,
      orderCount: 0 // New customer has 0 orders
    };

    // Add to mock data array so it persists in search for this session
    mockCustomers.push(newCustomer);
    
    // Select the newly created customer in the POS cart
    setCustomer(newCustomer);
    
    // Close modal
    handleClose();
  };

  const isFormValid = formData.phone.trim() !== '' && formData.name.trim() !== '';

  return (
    <div className="fixed inset-0 z-1300 flex items-center justify-center p-4">
      {/* Backdrop */}
      <div 
        className="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"
        onClick={handleClose}
      />
      
      {/* Modal Dialog */}
      <div className="relative w-full max-w-[650px] max-h-[90vh] bg-white rounded-xl shadow-2xl flex flex-col animate-in fade-in zoom-in-95 duration-200 overflow-hidden">
        
        {/* Header */}
        <div className="flex justify-between items-start p-5 border-b border-slate-100">
          <div>
            <h2 className="text-[18px] font-bold text-slate-800">Thêm khách thành viên</h2>
            <p className="text-[13px] text-slate-500 mt-1">Khách lẻ không cần mở form này. Chỉ dùng khi cần nhận diện khách thành viên.</p>
          </div>
          <button onClick={handleClose} className="text-slate-400 hover:text-red-500 hover:bg-red-50 p-2 rounded-lg transition-colors">
            <X size={20} />
          </button>
        </div>

        {/* Body */}
        <div className="p-6 overflow-y-auto flex flex-col gap-6 bg-slate-50">
          
          <div className="grid grid-cols-2 gap-5">
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1.5">
                Điện thoại <span className="text-red-500">*</span>
              </label>
              <input 
                type="text" 
                name="phone"
                value={formData.phone}
                onChange={handleChange}
                className="w-full h-[38px] px-3 border border-slate-300 rounded-sm focus:border-blue-500 focus:outline-hidden focus:ring-1 focus:ring-blue-500 text-sm"
              />
              {formData.phone && <div className="text-[11px] text-blue-500 mt-1">Đang kiểm tra</div>}
            </div>
            <div>
              <label className="block text-sm font-medium text-slate-700 mb-1.5">
                Tên khách hàng <span className="text-red-500">*</span>
              </label>
              <input 
                type="text" 
                name="name"
                value={formData.name}
                onChange={handleChange}
                autoFocus
                className="w-full h-[38px] px-3 border border-slate-300 rounded-sm focus:border-blue-500 focus:outline-hidden focus:ring-1 focus:ring-blue-500 text-sm"
              />
            </div>
          </div>

          <div>
            <label className="block text-sm font-medium text-slate-700 mb-1.5">
              Ngày sinh của bé <span className="text-slate-400 font-normal">(không bắt buộc)</span>
            </label>
            <input 
              type="date" 
              name="dob"
              value={formData.dob}
              onChange={handleChange}
              className="w-full h-[38px] px-3 border border-slate-300 rounded-sm focus:border-blue-500 focus:outline-hidden focus:ring-1 focus:ring-blue-500 text-sm text-slate-600"
            />
            <p className="text-[12px] text-slate-500 mt-1.5 leading-relaxed">
              Có thể gõ liên tiếp 8 số (vd: 04052020) hoặc bấm nút lịch để chọn. Dùng để gợi ý sản phẩm phù hợp qua Zalo OA.
            </p>
          </div>

          <div>
            <h3 className="text-xs font-bold text-slate-500 uppercase tracking-wider mb-4 border-b border-slate-200 pb-2">Thông tin thêm</h3>
            
            <div className="flex flex-col gap-4">
              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1.5">Địa chỉ</label>
                <input 
                  type="text" 
                  name="address"
                  value={formData.address}
                  onChange={handleChange}
                  className="w-full h-[38px] px-3 border border-slate-300 rounded-sm focus:border-blue-500 focus:outline-hidden focus:ring-1 focus:ring-blue-500 text-sm"
                />
              </div>
              
              <div className="grid grid-cols-2 gap-5">
                <div>
                  <label className="block text-sm font-medium text-slate-700 mb-1.5">Email</label>
                  <input 
                    type="email" 
                    name="email"
                    value={formData.email}
                    onChange={handleChange}
                    className="w-full h-[38px] px-3 border border-slate-300 rounded-sm focus:border-blue-500 focus:outline-hidden focus:ring-1 focus:ring-blue-500 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium text-slate-700 mb-1.5">Mã số thuế</label>
                  <input 
                    type="text" 
                    name="mst"
                    value={formData.mst}
                    onChange={handleChange}
                    className="w-full h-[38px] px-3 border border-slate-300 rounded-sm focus:border-blue-500 focus:outline-hidden focus:ring-1 focus:ring-blue-500 text-sm"
                  />
                </div>
              </div>

              <div>
                <label className="block text-sm font-medium text-slate-700 mb-1.5">Ghi chú</label>
                <input 
                  type="text" 
                  name="note"
                  value={formData.note}
                  onChange={handleChange}
                  className="w-full h-[38px] px-3 border border-slate-300 rounded-sm focus:border-blue-500 focus:outline-hidden focus:ring-1 focus:ring-blue-500 text-sm"
                />
              </div>
            </div>
          </div>
        </div>

        {/* Footer */}
        <div className="p-4 border-t border-slate-200 flex justify-end gap-3 bg-white">
          <button 
            onClick={handleClose}
            className="px-6 py-2 bg-white border border-slate-300 text-slate-700 font-medium rounded-sm hover:bg-slate-50 transition-colors text-sm"
          >
            Khách lẻ
          </button>
          <button 
            onClick={handleSave}
            disabled={!isFormValid}
            className={`px-6 py-2 font-medium rounded-sm text-sm transition-colors ${isFormValid ? 'bg-[#3b82f6] hover:bg-[#2563eb] text-white shadow-xs' : 'bg-slate-200 text-slate-400 cursor-not-allowed'}`}
          >
            Lưu và chọn
          </button>
        </div>

      </div>
    </div>
  );
}
