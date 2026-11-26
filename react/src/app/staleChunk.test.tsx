import { render, screen } from '@testing-library/react'
import { RouterProvider, createMemoryRouter } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { RouteError } from './shell/RouteError'
import { installStaleChunkReload, isStaleChunkError, reloadForNewVersion } from './staleChunk'

const stale = () => new TypeError('Failed to fetch dynamically imported module: http://shop/wp-content/plugins/tgs_pos/react/dist/assets/StockReportPage-CIslfSrC.js')

describe('staleChunk', () => {
  beforeEach(() => sessionStorage.clear())

  it('nhận ra lỗi tệp màn cũ của các trình duyệt', () => {
    expect(isStaleChunkError(stale())).toBe(true)
    expect(isStaleChunkError(new TypeError('error loading dynamically imported module'))).toBe(true)
    expect(isStaleChunkError(new TypeError('Importing a module script failed.'))).toBe(true)
    expect(isStaleChunkError(new Error('Không đọc được đơn'))).toBe(false)
    expect(isStaleChunkError(undefined)).toBe(false)
  })

  it('tải lại một lần, không lặp trong 30 giây', () => {
    const reload = vi.fn()
    expect(reloadForNewVersion(reload, 1_000_000)).toBe(true)
    expect(reloadForNewVersion(reload, 1_010_000)).toBe(false)
    expect(reload).toHaveBeenCalledTimes(1)
    expect(reloadForNewVersion(reload, 1_040_001)).toBe(true)
    expect(reload).toHaveBeenCalledTimes(2)
  })

  it('vite:preloadError: chặn lỗi lan ra khi tải lại', () => {
    const target = new EventTarget() as unknown as Window
    const reload = vi.fn()
    installStaleChunkReload(target, reload)
    const ev = new Event('vite:preloadError', { cancelable: true })
    target.dispatchEvent(ev)
    expect(ev.defaultPrevented).toBe(true)
    expect(reload).toHaveBeenCalledTimes(1)
    // Lần thứ hai ngay sau đó: không tải lại nữa, để lỗi hiện ra màn lỗi thân thiện.
    const again = new Event('vite:preloadError', { cancelable: true })
    target.dispatchEvent(again)
    expect(again.defaultPrevented).toBe(false)
    expect(reload).toHaveBeenCalledTimes(1)
  })
})

describe('RouteError', () => {
  const reload = vi.fn()
  beforeEach(() => {
    sessionStorage.clear()
    vi.stubGlobal('location', { ...window.location, reload, assign: vi.fn() })
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    reload.mockReset()
  })

  function renderError(err: unknown) {
    const router = createMemoryRouter([{ path: '/', element: <Boom err={err} />, errorElement: <RouteError /> }])
    render(<RouterProvider router={router} />)
  }

  it('lỗi tệp màn cũ: báo đang tải lại và tải lại một lần', () => {
    renderError(stale())
    expect(screen.getByRole('status').textContent).toContain('Đã có bản POS mới, đang tải lại')
    expect(reload).toHaveBeenCalledTimes(1)
  })

  it('vừa tải lại rồi vẫn lỗi: hiện màn lỗi tiếng Việt, không lặp', () => {
    sessionStorage.setItem('tgs_pos_stale_reload_at', String(Date.now()))
    renderError(stale())
    expect(screen.getByRole('alert').textContent).toContain('POS vừa được cập nhật')
    expect(screen.getByRole('button', { name: 'Tải lại' })).toBeTruthy()
    expect(reload).not.toHaveBeenCalled()
  })

  it('lỗi khác: câu tiếng Việt, không có "Unexpected Application Error"', () => {
    renderError(new Error('x is undefined'))
    const box = screen.getByRole('alert')
    expect(box.textContent).toContain('Không mở được màn này')
    expect(box.textContent).not.toContain('Unexpected Application Error')
    expect(screen.getByRole('button', { name: 'Về màn bán' })).toBeTruthy()
  })
})

function Boom({ err }: { err: unknown }): never {
  throw err
}
