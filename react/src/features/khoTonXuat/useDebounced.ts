// [2026-11-25 Võ Hoàng] Trễ giá trị gõ (ô tìm mã, ô lọc cột) trước khi gọi website (đóng góp)
import { useEffect, useState } from 'react'

export function useDebounced<T>(value: T, ms: number): T {
  const [v, setV] = useState(value)
  useEffect(() => {
    const t = setTimeout(() => setV(value), ms)
    return () => clearTimeout(t)
  }, [value, ms])
  return v
}
