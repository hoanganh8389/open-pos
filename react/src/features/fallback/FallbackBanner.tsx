import { useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { LOCAL_SOURCE } from '@/api/client'
import { useFallback } from '@/application/fallbackStore'
import { offlineExpiredMessage, offlineStaleNote, useOfflineBoot } from '@/application/offlineBoot'
import { POOL_WARN, useCodePool } from './codePool'
import { bannerTexts } from './offlineLocal'

// Dải "Đang bán chế độ dự phòng" (docs 16 §3.1) + vòng phát lại: hàng đợi còn đơn thì REPLAY_MS một lần thử gửi lên
// API kế toán; gửi được hết thì tự tắt chế độ dự phòng.

const REPLAY_MS = 20_000
/** Dự phòng tự bật, không còn đơn chờ: chu kỳ thử nối lại máy chủ (tải lại bootstrap; được là tắt dự phòng). */
const PROBE_MS = 15_000
const EXPIRED = 'Phiên đăng nhập hết hạn — tải lại trang (F5) để gửi đơn dự phòng.'

export function FallbackBanner() {
  const { active, manual, queue, legacyCount, replaying, replay, setActive, load, authExpired } = useFallback()
  // NT-BH-077 (L4): số phiếu thật còn giữ trên máy (dự phòng in số này lên bill).
  const reserve = useCodePool((s) => s.pool?.codes.length ?? null)
  const qc = useQueryClient()
  const offline = useOfflineBoot()
  const t = bannerTexts(LOCAL_SOURCE)

  useEffect(() => {
    void load()
  }, [load])

  // [2026-12-12 Võ Hoàng] Dự phòng tự bật mà không còn đơn chờ gửi: trước đây chỉ tắt khi bán được một đơn qua API hoặc tải lại
  // trang → dải treo sau khi có mạng lại. Giờ thử nối máy chủ định kỳ + ngay khi trình duyệt báo có mạng (đóng góp)
  const probing = active && !manual && !queue.length
  useEffect(() => {
    if (!probing) return
    const probe = () => void qc.refetchQueries({ queryKey: ['bootstrap'], type: 'active' })
    const t = setInterval(probe, PROBE_MS)
    window.addEventListener('online', probe)
    return () => {
      clearInterval(t)
      window.removeEventListener('online', probe)
    }
  }, [probing, qc])

  // Tắt dự phòng → khuyến mại tính lại bằng Core (bỏ kết quả lưu lúc mất mạng và câu báo "kế toán kiểm lại khi gửi bù").
  useEffect(() => {
    if (!active) void qc.invalidateQueries({ queryKey: ['core-promotions'] })
  }, [active, qc])

  useEffect(() => {
    if (!queue.length) return
    const timer = setInterval(() => void runReplay(false), REPLAY_MS)
    // G9a: trình duyệt báo có mạng lại → gửi bù ngay (shop local), không chờ chu kỳ.
    const now = () => void runReplay(false)
    if (LOCAL_SOURCE) window.addEventListener('online', now)
    return () => {
      clearInterval(timer)
      if (LOCAL_SOURCE) window.removeEventListener('online', now)
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- chỉ cần biết hàng đợi có / không
  }, [queue.length > 0])

  async function runReplay(loud: boolean) {
    const r = await replay()
    if (r.sent) {
      toast.success(`Đã gửi ${r.sent} đơn ${LOCAL_SOURCE ? 'mất mạng lên website' : 'dự phòng lên kế toán'}${r.left ? `, còn ${r.left}` : ''}.`)
      // NT-BH-077: biên nhận "chờ duyệt" — đơn đã ghi sổ theo tiền đã thu, quản lý xem ở BH13.
      if (r.pending) toast.warning(`${r.pending} đơn chờ quản lý duyệt`, { description: r.reasons.slice(0, 3).join('; ') })
      void qc.invalidateQueries({ queryKey: ['orders'] })
      void qc.invalidateQueries({ queryKey: ['stock'] })
    } else if (loud && r.left) toast.message(useFallback.getState().authExpired ? EXPIRED : t.still)
  }

  // G9a: shop local mở bằng dữ liệu lưu máy quá hạn → dải báo không bán được.
  if (LOCAL_SOURCE && offline.expired) return (
    <div role="alert" className="relative z-[60] bg-destructive px-3 py-1.5 text-sm text-destructive-foreground" data-testid="offline-expired">
      {offlineExpiredMessage(offline.expired)}
    </div>
  )
  if (!active && !queue.length) return legacyCount ? (
    <div role="status" className="bg-warning px-3 py-1.5 text-sm text-warning-foreground">
      {legacyCount} đơn dự phòng từ phiên bản cũ cần đối soát chi nhánh trước khi gửi.
    </div>
  ) : null
  return (
    // NT-BH-077 (L5): dải nổi trên lớp nền theme của vỏ WP (trước bị che trên màn bán).
    <div role="status" className="relative z-[60] flex flex-wrap items-center gap-2 bg-warning px-3 py-1.5 text-sm text-warning-foreground" data-testid="fallback-banner">
      <strong>{active ? t.on : t.left}</strong>
      <span>
        {authExpired ? EXPIRED : t.why} {queue.length} đơn chờ gửi {t.dest}.
        {LOCAL_SOURCE && offline.day && <> <span data-testid="offline-stale">{offlineStaleNote(offline.day)}</span></>}
        {legacyCount > 0 && <> {legacyCount} đơn từ phiên bản cũ cần đối soát chi nhánh.</>}
        {/* [2026-12-09 11:43 PM Võ Hoàng] NGHIEM-THU — NT-BH-112 (W-11): đơn chỉ còn trên máy này tới khi gửi xong (đóng góp) */}
        {queue.length > 0 && <> Không xoá dữ liệu trình duyệt, không đổi máy cho tới khi gửi xong.</>}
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
