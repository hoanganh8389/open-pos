/// <reference types="vite/client" />

interface ImportMetaEnv {
  /** mock (mặc định) | hybrid | real (docs 13 §1). */
  readonly VITE_API_MODE?: 'mock' | 'hybrid' | 'real'
  /** Chế độ hybrid: các nhóm đi API thật, cách nhau bằng dấu phẩy (catalog, auth, bootstrap, orders). */
  readonly VITE_API_REAL?: string
  /** Gốc API, mặc định /api/v1. */
  readonly VITE_API_BASE?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
