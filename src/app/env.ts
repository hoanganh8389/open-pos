export const API_MODE = import.meta.env.VITE_API_MODE ?? 'mock'

export const REAL_GROUPS = (import.meta.env.VITE_API_REAL ?? '')
  .split(',')
  .map((s) => s.trim())
  .filter(Boolean)

/** Có phần nào đang chạy bằng dữ liệu giả không (hiện dải cảnh báo, in "BẢN THỬ"). */
export const USES_FAKE_DATA = API_MODE !== 'real'
