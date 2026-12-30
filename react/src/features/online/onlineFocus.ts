// [2026-12-25 10:15 AM Võ Hoàng] NGHIEM-THU — NT-BH-145: bấm "Xem" ở thông báo "khách vừa phản hồi" → tab Đơn online mở bộ lọc "Khách phản hồi (chưa xem)" (đóng góp)
import { useSyncExternalStore } from 'react'
import { toast } from 'sonner'
import { pageTabs } from '@/features/sale/legacy/pageTabs'

// Cùng khuôn transferFocus: thông báo đặt lệnh rồi mở tab; màn Đơn online (mới mở hay đang mở sẵn) nghe và đổi bộ lọc.
let seq = 0
let pending = false
const listeners = new Set<() => void>()

export const onlineFocus = {
  get: () => seq,
  set() {
    seq += 1
    pending = true
    for (const l of listeners) l()
  },
  subscribe(l: () => void) {
    listeners.add(l)
    return () => listeners.delete(l)
  },
  /** Màn nhận lệnh: true một lần cho mỗi lần bấm (màn mở sau cú bấm vẫn nhận được). */
  take(): boolean {
    const p = pending
    pending = false
    return p
  },
  /** Chỉ cho test. */
  reset: () => {
    seq = 0
    pending = false
  },
}

export function useOnlineFocus(): number {
  return useSyncExternalStore(onlineFocus.subscribe, onlineFocus.get, onlineFocus.get)
}

/** Tiếng "ting" ngắn báo khách vừa phản hồi (trình duyệt chặn âm thanh trước lần bấm đầu thì im lặng). */
export function chime(): void {
  try {
    const Ctx = (window.AudioContext ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext)
    if (!Ctx) return
    const ctx = new Ctx()
    const tone = (freq: number, at: number) => {
      const o = ctx.createOscillator()
      const g = ctx.createGain()
      o.frequency.value = freq
      g.gain.setValueAtTime(0.0001, ctx.currentTime + at)
      g.gain.exponentialRampToValueAtTime(0.25, ctx.currentTime + at + 0.02)
      g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + at + 0.35)
      o.connect(g).connect(ctx.destination)
      o.start(ctx.currentTime + at)
      o.stop(ctx.currentTime + at + 0.4)
    }
    tone(880, 0)
    tone(1320, 0.18)
    setTimeout(() => void ctx.close(), 1000)
  } catch {
    // nuot-loi: không phát được âm thanh thì vẫn còn thông báo trên màn
  }
}

/** NT-BH-145: số đơn có phản hồi chưa xem tăng → chuông + thông báo "Xem" (mở tab Đơn online, lọc phản hồi). Gọi từ useOnlineBadge. */
export function alertOnlineFeedback(added: number): void {
  chime()
  toast.warning(`Khách vừa phản hồi ${added} đơn online (sửa / huỷ / nhắn / khiếu nại).`, {
    duration: 15_000,
    action: { label: 'Xem', onClick: () => { onlineFocus.set(); const t = pageTabs.get().tabs.find((x) => x.route === 'online-orders'); if (t) pageTabs.activate(t.id) } },
  })
}
