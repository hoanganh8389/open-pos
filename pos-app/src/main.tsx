import React from 'react';
import ReactDOM from 'react-dom/client';
import { QueryClient } from '@tanstack/react-query';
import { PersistQueryClientProvider } from '@tanstack/react-query-persist-client';
import { createSyncStoragePersister } from '@tanstack/query-sync-storage-persister';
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

/** Bump this when query response shapes change incompatibly. */
const CACHE_BUSTER = 'tgs-pos-v1';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      retry: 1,
      refetchOnWindowFocus: false,
      // Data considered fresh for 5 minutes; persisted up to 24h.
      staleTime: 5 * 60 * 1000,
      gcTime: 24 * 60 * 60 * 1000,
    },
  },
});

const persister = createSyncStoragePersister({
  storage: window.localStorage,
  key: 'tgs-pos-rq-cache',
  // Throttle to avoid blocking on every micro-update.
  throttleTime: 1000,
});

ReactDOM.createRoot(root).render(
  <React.StrictMode>
    <PersistQueryClientProvider
      client={queryClient}
      persistOptions={{
        persister,
        maxAge: 24 * 60 * 60 * 1000,
        buster: CACHE_BUSTER,
        // Persist only safe, non-volatile queries (products, categories,
        // customers, payment gateways, settings). Skip checkout/payment status.
        dehydrateOptions: {
          shouldDehydrateQuery: (q) => {
            const key = String(q.queryKey?.[0] ?? '');
            return [
              'products',
              'product',
              'categories',
              'customers',
              'customer',
              'payment-gateways',
              'settings',
            ].includes(key);
          },
        },
      }}
    >
      <BrowserRouter basename={new URL(config.posBase).pathname}>
        <App />
        <Toaster position="top-right" richColors closeButton />
      </BrowserRouter>
    </PersistQueryClientProvider>
  </React.StrictMode>,
);
