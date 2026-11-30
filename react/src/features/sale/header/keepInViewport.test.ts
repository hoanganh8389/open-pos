// [2026-11-30 Võ Hoàng] Mega menu Báo cáo không tràn khỏi màn (đóng góp)
import { describe, expect, it } from 'vitest'
import { clampPanelLeft } from './keepInViewport'

describe('clampPanelLeft — khối menu nằm trong khung nhìn (mép 8px)', () => {
  it('tràn trái (nút Báo cáo gần mép trái, khối neo phải mọc sang trái) → dời sang phải, mép trái = 8', () => {
    // nhóm ở x=300, khối rộng 858 đang ở x=-400 → left tương đối = 8 − 300
    expect(clampPanelLeft(-400, 858, 300, 1024)).toBe(-292)
  })
  it('tràn phải → dời sang trái, mép phải = rộng màn − 8', () => {
    expect(clampPanelLeft(900, 300, 900, 1024)).toBe(1024 - 8 - 300 - 900)
  })
  it('khối rộng hơn màn → bám mép trái 8px', () => {
    expect(clampPanelLeft(-50, 2000, 0, 1024)).toBe(8)
  })
})
