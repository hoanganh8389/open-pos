import { create } from 'zustand';

const calculateTotals = (items, appliedPromotions = []) => {
  const subTotal = items.reduce((sum, item) => sum + (item.retailPrice * item.quantity), 0);
  
  let promoDiscount = 0;
  appliedPromotions.forEach(promo => {
    if (promo.type === 'percent_discount' || promo.type === 'fixed_price') {
      const cartItem = items.find(i => i.sku === promo.sku);
      if (cartItem) {
        const originalLineTotal = cartItem.retailPrice * cartItem.quantity;
        const newPrice = promo.discountPrice;
        const newLineTotal = newPrice * cartItem.quantity;
        promoDiscount += (originalLineTotal - newLineTotal);
      }
    }
  });

  const discount = 0; 
  const finalDiscount = discount + promoDiscount;
  const grandTotal = Math.max(0, subTotal - finalDiscount);
  
  return { subTotal, discount: finalDiscount, grandTotal };
};

export const useCartStore = create((set, get) => ({
  cartItems: [],
  appliedPromotions: [],
  totals: {
    subTotal: 0,
    discount: 0,
    grandTotal: 0,
  },
  selectedCustomer: {
    id: 1,
    name: 'Khách lẻ',
    phone: '',
    address: '',
    email: '',
    mst: ''
  },
  
  // Tab Management
  tabs: [1],
  activeTabId: 1,
  savedCarts: {},

  switchTab: (tabId) => set((state) => {
    if (state.activeTabId === tabId) return state;

    // Save current state
    const newSavedCarts = {
      ...state.savedCarts,
      [state.activeTabId]: {
        cartItems: state.cartItems,
        appliedPromotions: state.appliedPromotions,
        totals: state.totals,
        selectedCustomer: state.selectedCustomer
      }
    };

    // Load new state
    const targetCart = newSavedCarts[tabId] || {
      cartItems: [],
      appliedPromotions: [],
      totals: { subTotal: 0, discount: 0, grandTotal: 0 },
      selectedCustomer: { id: 1, name: 'Khách lẻ', phone: '', address: '', email: '', mst: '' }
    };

    return {
      activeTabId: tabId,
      savedCarts: newSavedCarts,
      ...targetCart
    };
  }),

  addTab: () => set((state) => {
    const newTabId = Math.max(...state.tabs) + 1;
    const newTabs = [...state.tabs, newTabId];
    
    // Save current state
    const newSavedCarts = {
      ...state.savedCarts,
      [state.activeTabId]: {
        cartItems: state.cartItems,
        appliedPromotions: state.appliedPromotions,
        totals: state.totals,
        selectedCustomer: state.selectedCustomer
      }
    };

    return {
      tabs: newTabs,
      activeTabId: newTabId,
      savedCarts: newSavedCarts,
      cartItems: [],
      appliedPromotions: [],
      totals: { subTotal: 0, discount: 0, grandTotal: 0 },
      selectedCustomer: { id: 1, name: 'Khách lẻ', phone: '', address: '', email: '', mst: '' }
    };
  }),

  removeTab: (tabId) => set((state) => {
    if (state.tabs.length === 1) return state; // Don't close the last tab

    const newTabs = state.tabs.filter(id => id !== tabId);
    const newSavedCarts = { ...state.savedCarts };
    delete newSavedCarts[tabId];

    if (state.activeTabId === tabId) {
      // Switching to the first available tab
      const nextTabId = newTabs[newTabs.length - 1];
      const targetCart = newSavedCarts[nextTabId] || {
        cartItems: [],
        appliedPromotions: [],
        totals: { subTotal: 0, discount: 0, grandTotal: 0 },
        selectedCustomer: { id: 1, name: 'Khách lẻ', phone: '', address: '', email: '', mst: '' }
      };

      return {
        tabs: newTabs,
        activeTabId: nextTabId,
        savedCarts: newSavedCarts,
        ...targetCart
      };
    }

    return {
      tabs: newTabs,
      savedCarts: newSavedCarts
    };
  }),
  
  addToCart: (product) => set((state) => {
    const existingItemIndex = state.cartItems.findIndex(item => item.sku === product.sku);
    let newItems = [...state.cartItems];
    
    if (existingItemIndex >= 0) {
      newItems[existingItemIndex].quantity += 1;
    } else {
      newItems.push({
        ...product,
        quantity: 1,
        discountPercent: 0,
        discountAmount: 0,
      });
    }
    
    return {
      cartItems: newItems,
      totals: calculateTotals(newItems, state.appliedPromotions)
    };
  }),

  updateQuantity: (sku, quantity) => set((state) => {
    const newItems = state.cartItems.map(item => 
      item.sku === sku ? { ...item, quantity: Math.max(1, quantity) } : item
    );
    return {
      cartItems: newItems,
      totals: calculateTotals(newItems, state.appliedPromotions)
    };
  }),

  updateItemNote: (sku, note) => set((state) => {
    const newItems = state.cartItems.map(item => 
      item.sku === sku ? { ...item, note } : item
    );
    return {
      cartItems: newItems
    };
  }),

  removeFromCart: (sku) => set((state) => {
    const newItems = state.cartItems.filter(item => item.sku !== sku);
    return {
      cartItems: newItems,
      totals: calculateTotals(newItems, state.appliedPromotions)
    };
  }),

  togglePromotion: (promotion) => set((state) => {
    const isApplied = state.appliedPromotions.some(p => p.id === promotion.id);
    const newPromos = isApplied 
      ? state.appliedPromotions.filter(p => p.id !== promotion.id)
      : [...state.appliedPromotions, promotion];
    
    return {
      appliedPromotions: newPromos,
      totals: calculateTotals(state.cartItems, newPromos)
    };
  }),

  clearCart: () => set({
    cartItems: [],
    appliedPromotions: [],
    totals: { subTotal: 0, discount: 0, grandTotal: 0 }
  }),

  setCustomer: (customer) => set({
    selectedCustomer: customer
  })
}));
