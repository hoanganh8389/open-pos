import { create } from 'zustand';

export const useUIStore = create((set) => ({
  // Admin Page Modal State
  adminPageModal: {
    isOpen: false,
    activeKey: '',
    title: '',
  },
  
  openAdminPageModal: (activeKey, title) => set({
    adminPageModal: { isOpen: true, activeKey, title }
  }),
  
  closeAdminPageModal: () => set({
    adminPageModal: { isOpen: false, activeKey: '', title: '' }
  }),

  // Barcode Scanner Modal State
  isBarcodeScannerOpen: false,
  openBarcodeScanner: () => set({ isBarcodeScannerOpen: true }),
  closeBarcodeScanner: () => set({ isBarcodeScannerOpen: false }),

  isSearchModalOpen: false,
  isPromotionModalOpen: false,
  isCheckoutModalOpen: false,
  isReturnExchangeModalOpen: false,
  isHistoryModalOpen: false,
  isCreateCustomerModalOpen: false,
  isReceiptModalOpen: false,
  receiptData: null,
  createCustomerInitialPhone: '',

  openSearchModal: () => set({ isSearchModalOpen: true }),
  closeSearchModal: () => set({ isSearchModalOpen: false }),
  
  openPromotionModal: () => set({ isPromotionModalOpen: true }),
  closePromotionModal: () => set({ isPromotionModalOpen: false }),

  openCheckoutModal: () => set({ isCheckoutModalOpen: true }),
  closeCheckoutModal: () => set({ isCheckoutModalOpen: false }),

  openReturnExchangeModal: () => set({ isReturnExchangeModalOpen: true }),
  closeReturnExchangeModal: () => set({ isReturnExchangeModalOpen: false }),

  openHistoryModal: () => set({ isHistoryModalOpen: true }),
  closeHistoryModal: () => set({ isHistoryModalOpen: false }),

  openCreateCustomerModal: (phone = '') => set({ isCreateCustomerModalOpen: true, createCustomerInitialPhone: phone }),
  closeCreateCustomerModal: () => set({ isCreateCustomerModalOpen: false }),

  openReceiptModal: (data) => set({ isReceiptModalOpen: true, receiptData: data }),
  closeReceiptModal: () => set({ isReceiptModalOpen: false, receiptData: null }),
}));
