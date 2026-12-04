// [2026-12-04 Võ Hoàng] Hiệu ứng động giao diện theo dịp: mặc định, nhớ theo máy, nút chỉ hiện khi giao diện có hiệu ứng (đóng góp)
import type { ReactNode } from 'react'
import { render, screen, fireEvent } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { LegacyInvoiceTabs } from './legacy/LegacyInvoiceTabs'
import { DipLeHieuUng } from './DipLeHieuUng'
import { HIEU_UNG_KEY, HIEU_UNG_TEMPLATE_ID, macDinhBat, mauHieuUng, useHieuUng } from './hieuUng'

// [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: thanh tab hoá đơn đọc quyền quà tay từ bootstrap (react-query) — bọc QueryClient (đóng góp).
const qc = ({ children }: { children: ReactNode }) => <QueryClientProvider client={new QueryClient()}>{children}</QueryClientProvider>

function datTemplate(html: string) {
  const t = document.createElement('template')
  t.id = HIEU_UNG_TEMPLATE_ID
  t.innerHTML = html
  document.body.appendChild(t)
}

describe('hiệu ứng động giao diện theo dịp', () => {
  beforeEach(() => {
    window.localStorage.removeItem(HIEU_UNG_KEY)
    useHieuUng.setState({ bat: true })
  })
  afterEach(() => {
    document.getElementById(HIEU_UNG_TEMPLATE_ID)?.remove()
  })

  it('mặc định: chưa chọn thì bật, máy đặt giảm chuyển động thì tắt; đã chọn thì theo lựa chọn', () => {
    expect(macDinhBat(null, false)).toBe(true)
    expect(macDinhBat(null, true)).toBe(false)
    expect(macDinhBat('tat', false)).toBe(false)
    expect(macDinhBat('bat', true)).toBe(true)
    expect(macDinhBat('lạ', false)).toBe(true)
  })

  it('bấm đổi thì nhớ trên máy (localStorage)', () => {
    useHieuUng.getState().doi()
    expect(useHieuUng.getState().bat).toBe(false)
    expect(window.localStorage.getItem(HIEU_UNG_KEY)).toBe('tat')
    useHieuUng.getState().doi()
    expect(useHieuUng.getState().bat).toBe(true)
    expect(window.localStorage.getItem(HIEU_UNG_KEY)).toBe('bat')
  })

  it('không có template (giao diện không có hiệu ứng) → null; có → nội dung template', () => {
    expect(mauHieuUng()).toBeNull()
    datTemplate('<div class="tgs-dl-tuyet"></div>')
    expect(mauHieuUng()).toContain('tgs-dl-tuyet')
  })

  it('lớp động không nhận đọc màn hình, chứa đúng phần tử máy chủ dựng', () => {
    const { container } = render(<DipLeHieuUng html='<div class="tgs-dl-xe"></div>' />)
    const lop = container.querySelector('.tgs-dl-dong')
    expect(lop?.getAttribute('aria-hidden')).toBe('true')
    expect(lop?.querySelector('.tgs-dl-xe')).not.toBeNull()
  })

  it('thanh tab hoá đơn: giao diện không có hiệu ứng thì không có nút', () => {
    render(<LegacyInvoiceTabs focus={false} onToggleFocus={() => {}} />, { wrapper: qc })
    expect(screen.queryByText(/Hiệu ứng:/)).toBeNull()
  })

  it('thanh tab hoá đơn: có hiệu ứng thì có nút Bật / Tắt, bấm đổi trạng thái', () => {
    datTemplate('<div class="tgs-dl-tuyet"></div>')
    render(<LegacyInvoiceTabs focus={false} onToggleFocus={() => {}} />, { wrapper: qc })
    const nut = screen.getByText('Hiệu ứng: Bật').closest('button')!
    expect(nut.getAttribute('aria-pressed')).toBe('true')
    fireEvent.click(nut)
    expect(screen.getByText('Hiệu ứng: Tắt')).toBeTruthy()
    expect(useHieuUng.getState().bat).toBe(false)
  })
})
