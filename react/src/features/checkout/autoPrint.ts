// [2026-12-11 Võ Hoàng] Ớt Chuông — bán nhanh như POS cũ: thanh toán xong (tiền mặt / chuyển khoản đã xác nhận / QR đã trả; công tắc
// kế toán phát hành TẮT thì sau bước "Khách xuất hoá đơn") → TỰ IN bill (kèm bill Z nếu có, cùng một lượt như trước); in xong thì
// màn kết quả tự đóng, máy bán sẵn sàng đơn mới. In lỗi / quá giờ → giữ màn kết quả để bấm In bill lại. In lại đơn cũ: màn Đơn hàng.
// Bước "Khách xuất hoá đơn" tự in bill khi xong (onPrint) — lượt in đó cũng được tính, không in lần hai. (đóng góp)
import { useCallback, useEffect, useRef, useState } from 'react'

export type PrintStatus = 'printing' | 'done' | 'failed'
export type PrintState = { orderId: string; status: PrintStatus }

/** Việc cần làm với đơn đang ở màn kết quả: in (chưa in lần nào), đóng (đã in xong), chờ (đang in / in lỗi / chưa tới lượt). */
export function autoPrintStep(orderId: string | undefined, ready: boolean, s: PrintState | null): 'start' | 'close' | 'wait' {
  if (!orderId || !ready) return 'wait'
  if (s?.orderId !== orderId) return 'start'
  return s.status === 'done' ? 'close' : 'wait'
}

type Options = {
  /** Đơn đang ở màn kết quả (checkout.result). */
  orderId: string | undefined
  /** Tới lượt màn kết quả: có bill để in và không còn bước hoá đơn nào đang mở. */
  ready: boolean
  /** In bill của đơn đó; null = chưa có bill. true = in xong. */
  print: () => Promise<boolean> | null
  /** In xong → đóng màn kết quả, về đơn mới. */
  onDone: () => void
}

export function useAutoPrint({ orderId, ready, print, onDone }: Options) {
  const [state, setState] = useState<PrintState | null>(null)
  const latest = useRef({ print, onDone })
  /** Đơn đang in dở (chặn bấm In bill trùng khi hộp in chưa đóng). */
  const printing = useRef<string | null>(null)
  useEffect(() => {
    latest.current = { print, onDone }
  })

  /** In bill của đơn đang ở màn kết quả (tự động hoặc bấm In bill). Đang in thì bỏ qua lần bấm trùng. */
  const printNow = useCallback(() => {
    if (!orderId || printing.current === orderId) return
    const job = latest.current.print()
    if (!job) return
    printing.current = orderId
    setState({ orderId, status: 'printing' })
    const end = (ok: boolean) => {
      if (printing.current === orderId) printing.current = null
      setState((cur) => (cur?.orderId === orderId ? { orderId, status: ok ? 'done' : 'failed' } : cur))
    }
    void job.then(end, () => end(false))
  }, [orderId])

  const step = autoPrintStep(orderId, ready, state)
  useEffect(() => {
    if (step === 'start') printNow()
    else if (step === 'close') latest.current.onDone()
  }, [step, printNow])

  return { status: state && state.orderId === orderId ? state.status : null, print: printNow }
}
