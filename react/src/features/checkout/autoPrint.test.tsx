// [2026-12-11 Võ Hoàng] Ớt Chuông — in tự động sau thanh toán, in xong tự đóng màn kết quả; in lỗi thì giữ màn để in lại (đóng góp)
import { act, renderHook } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { autoPrintStep, useAutoPrint } from './autoPrint'

function deferred() {
  let resolve!: (ok: boolean) => void
  const promise = new Promise<boolean>((r) => (resolve = r))
  return { promise, resolve }
}

describe('autoPrintStep', () => {
  it('chưa tới lượt (còn bước hoá đơn / chưa có bill) → chờ; tới lượt chưa in → in; in xong → đóng; đang in / lỗi → chờ', () => {
    expect(autoPrintStep(undefined, true, null)).toBe('wait')
    expect(autoPrintStep('o1', false, null)).toBe('wait')
    expect(autoPrintStep('o1', true, null)).toBe('start')
    expect(autoPrintStep('o1', true, { orderId: 'o0', status: 'done' })).toBe('start')
    expect(autoPrintStep('o1', true, { orderId: 'o1', status: 'printing' })).toBe('wait')
    expect(autoPrintStep('o1', true, { orderId: 'o1', status: 'failed' })).toBe('wait')
    expect(autoPrintStep('o1', true, { orderId: 'o1', status: 'done' })).toBe('close')
  })
})

describe('useAutoPrint', () => {
  it('tới màn kết quả → tự in một lần; in xong → tự đóng (không bấm In bill / Bán đơn mới)', async () => {
    const job = deferred()
    const print = vi.fn(() => job.promise)
    const onDone = vi.fn()
    const { result } = renderHook(() => useAutoPrint({ orderId: 'o1', ready: true, print, onDone }))
    expect(print).toHaveBeenCalledTimes(1)
    expect(result.current.status).toBe('printing')
    act(() => result.current.print()) // bấm trùng khi đang in: bỏ qua
    expect(print).toHaveBeenCalledTimes(1)
    await act(async () => job.resolve(true))
    expect(onDone).toHaveBeenCalledTimes(1)
  })

  it('in lỗi → không đóng, báo lỗi; bấm In bill lại, in được → đóng', async () => {
    const first = deferred()
    const second = deferred()
    const print = vi.fn().mockReturnValueOnce(first.promise).mockReturnValueOnce(second.promise)
    const onDone = vi.fn()
    const { result } = renderHook(() => useAutoPrint({ orderId: 'o1', ready: true, print, onDone }))
    await act(async () => first.resolve(false))
    expect(result.current.status).toBe('failed')
    expect(onDone).not.toHaveBeenCalled()
    act(() => result.current.print())
    expect(print).toHaveBeenCalledTimes(2)
    await act(async () => second.resolve(true))
    expect(onDone).toHaveBeenCalledTimes(1)
  })

  it('print ném lỗi (promise reject) → coi như in lỗi, giữ màn', async () => {
    const print = vi.fn(() => Promise.reject(new Error('blocked')))
    const onDone = vi.fn()
    const { result } = renderHook(() => useAutoPrint({ orderId: 'o1', ready: true, print, onDone }))
    await act(async () => {})
    expect(result.current.status).toBe('failed')
    expect(onDone).not.toHaveBeenCalled()
  })

  it('bước "Khách xuất hoá đơn" (công tắc tắt) đã in bill lúc gửi thuế → không in lần hai; in xong thì màn kết quả tự đóng', async () => {
    const job = deferred()
    const print = vi.fn(() => job.promise)
    const onDone = vi.fn()
    const { result, rerender } = renderHook((p: { ready: boolean }) => useAutoPrint({ orderId: 'o1', ready: p.ready, print, onDone }), { initialProps: { ready: false } })
    expect(print).not.toHaveBeenCalled() // hộp hoá đơn đang mở: chưa tự in
    act(() => result.current.print()) // hộp hoá đơn bấm "Gửi thuế & in bill"
    rerender({ ready: true }) // hộp hoá đơn đóng
    expect(print).toHaveBeenCalledTimes(1)
    await act(async () => job.resolve(true))
    expect(onDone).toHaveBeenCalledTimes(1)
  })

  it('chưa có bill (print trả null) → không in, không đóng', () => {
    const onDone = vi.fn()
    const { result } = renderHook(() => useAutoPrint({ orderId: 'o1', ready: true, print: () => null, onDone }))
    expect(result.current.status).toBeNull()
    expect(onDone).not.toHaveBeenCalled()
  })
})
