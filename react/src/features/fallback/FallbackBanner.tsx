import { useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { useFallback } from './store'
import { POOL_WARN, useCodePool } from './codePool'

// Dải "Đang bán chế độ dự phòng" (docs 16 §3.1) + vòng phát lại: hàng đợi còn đơn thì REPLAY_MS một lần thử gửi lên
// API kế toán; gửi được hết thì tự tắt chế độ dự phòng.

const REPLAY_MS = 20_000
const EXPIRED = 'Phiên đăng nhập hết hạn — tải lại trang (F5) để gửi đơn dự phòng.'

export function FallbackBanner() {
  const { active, manual, queue, replaying, replay, setActive, load, authExpired } = useFallback()
  // NT-BH-077 (L4): số phiếu thật còn giữ trên máy (dự phòng in số này lên bill).
  const reserve = useCodePool((s) => s.pool?.codes.length ?? null)
  const qc = useQueryClient()

  useEffect(() => {
    void load()
  }, [load])

  useEffect(() => {
    if (!queue.length) return
    const t = setInterval(() => void runReplay(false), REPLAY_MS)
    return () => clearInterval(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps -- chỉ cần biết hàng đợi có / không
  }, [queue.length > 0])

  async function runReplay(loud: boolean) {
    const r = await replay()
    if (r.sent) {
      toast.success(`Đã gửi ${r.sent} đơn dự phòng lên kế toán${r.left ? `, còn ${r.left}` : ''}.`)
      // NT-BH-077: biên nhận "chờ duyệt" — đơn đã ghi sổ theo tiền đã thu, quản lý xem ở BH13.
      if (r.pending) toast.warning(`${r.pending} đơn chờ quản lý duyệt`, { description: r.reasons.slice(0, 3).join('; ') })
      void qc.invalidateQueries({ queryKey: ['orders'] })
      void qc.invalidateQueries({ queryKey: ['stock'] })
    } else if (loud && r.left) toast.message(useFallback.getState().authExpired ? EXPIRED : 'API kế toán vẫn chưa phản hồi.')
  }

  if (!active && !queue.length) return null
  return (
    // NT-BH-077 (L5): dải nổi trên lớp nền theme của vỏ WP (trước bị che trên màn bán).
    <div role="status" className="relative z-[60] flex flex-wrap items-center gap-2 bg-warning px-3 py-1.5 text-sm text-warning-foreground" data-testid="fallback-banner">
      <strong>{active ? 'Đang bán chế độ dự phòng' : 'Còn đơn dự phòng chưa gửi'}</strong>
      <span>
        {authExpired ? EXPIRED : 'API kế toán không phản hồi — đơn lưu trên máy và ở WP.'} {queue.length} đơn chờ gửi kế toán.
        {reserve !== null && active && <> Còn {reserve} số phiếu dự trữ{reserve <= POOL_WARN ? ' (sắp hết)' : ''}.</>}
      </span>
      <span className="ml-auto flex gap-1">
        {queue.length > 0 && (
          <Button size="sm" variant="outline" disabled={replaying} onClick={() => void runReplay(true)}>
            {replaying ? 'Đang gửi…' : 'Gửi lại ngay'}
          </Button>
        )}
        {active && !queue.length && (
          <Button size="sm" variant="outline" onClick={() => setActive(false)}>
            Tắt dự phòng
          </Button>
        )}
        {!active && (
          <Button size="sm" variant="outline" onClick={() => setActive(true, true)}>
            Bật dự phòng
          </Button>
        )}
        {manual && <span className="self-center text-xs">(bật tay)</span>}
      </span>
    </div>
  )
}
