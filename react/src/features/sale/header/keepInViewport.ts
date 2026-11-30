import { useLayoutEffect, useRef } from 'react'

// [2026-11-30 Võ Hoàng] Khối menu (nhất là mega Báo cáo, neo mép phải, mọc sang trái) tràn khỏi màn khi nút nhóm nằm gần mép trái /
// màn hẹp → bị cắt. Mở nhóm thì đo lại và dời khối vào khung nhìn: mép trái ≥ 8px, mép phải ≤ rộng màn − 8px; đổi cỡ màn thì đo lại (đóng góp)
export const VIEWPORT_GAP = 8

/** Vị trí `left` (so với nhóm chứa) để khối rộng `width` nằm trong khung nhìn; ưu tiên chỗ CSS đang đặt (`curLeft`, toạ độ màn). */
export function clampPanelLeft(curLeft: number, width: number, groupLeft: number, viewport: number, gap = VIEWPORT_GAP): number {
  const maxLeft = viewport - gap - width
  const left = Math.max(gap, Math.min(curLeft, maxLeft))
  return Math.round(left - groupLeft)
}

/** Gắn ref vào khối menu: khi `open` thì dời khối vào khung nhìn. */
export function useKeepInViewport(open: boolean) {
  const panelRef = useRef<HTMLDivElement>(null)
  useLayoutEffect(() => {
    const el = panelRef.current
    if (!open || !el) return
    const fit = () => {
      // Trả về vị trí CSS gốc rồi mới đo (mỗi lần mở / đổi cỡ màn).
      el.style.removeProperty('left')
      el.style.removeProperty('right')
      el.style.removeProperty('max-width')
      const vw = document.documentElement.clientWidth || window.innerWidth
      const room = vw - 2 * VIEWPORT_GAP
      const cssMax = parseFloat(getComputedStyle(el).maxWidth)
      if (!(cssMax <= room)) el.style.maxWidth = `${room}px` // không nới khối hẹp (320px) — chỉ thu khi màn hẹp hơn
      const r = el.getBoundingClientRect()
      if (!r.width || (r.left >= VIEWPORT_GAP && r.right <= vw - VIEWPORT_GAP)) return
      const host = el.offsetParent ?? el.parentElement
      const groupLeft = host ? host.getBoundingClientRect().left + host.clientLeft : 0
      el.style.left = `${clampPanelLeft(r.left, r.width, groupLeft, vw)}px`
      el.style.right = 'auto'
    }
    fit()
    window.addEventListener('resize', fit)
    return () => {
      window.removeEventListener('resize', fit)
      el.style.removeProperty('left')
      el.style.removeProperty('right')
      el.style.removeProperty('max-width')
    }
  }, [open])
  return panelRef
}
