import React from 'react';
import ReactDOM from 'react-dom/client';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { BrowserRouter } from 'react-router-dom';
import { Toaster } from 'sonner';
import App from './App';
import { readBootConfig } from '@/lib/boot';
import { configureAjax } from '@/lib/ajax';
import './index.css';

const root = document.getElementById('pos-root');
if (!root) {
  throw new Error('TGS POS: #pos-root not found in DOM.');
}

const config = readBootConfig(root);
configureAjax(config);

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: 1,
      refetchOnWindowFocus: false,
      staleTime: 30_000,
    },
  },
});

ReactDOM.createRoot(root).render(
  <React.StrictMode>
    <QueryClientProvider client={queryClient}>
      <BrowserRouter basename={new URL(config.posBase).pathname}>
        <App />
        <Toaster position="top-right" richColors closeButton />
      </BrowserRouter>
    </QueryClientProvider>
  </React.StrictMode>,
);
