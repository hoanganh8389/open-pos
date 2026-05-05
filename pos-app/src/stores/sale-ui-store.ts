import { create } from 'zustand';
import type { ProductFilter } from '@/api/products';

interface SaleUiState {
  searchQuery: string;
  filter: ProductFilter;
  setSearchQuery: (q: string) => void;
  setFilter: (f: ProductFilter) => void;
}

export const useSaleUiStore = create<SaleUiState>((set) => ({
  searchQuery: '',
  filter: 'strategic',
  setSearchQuery: (q) => set({ searchQuery: q }),
  setFilter: (f) => set({ filter: f }),
}));
