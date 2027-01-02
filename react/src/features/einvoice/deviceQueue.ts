import { toast } from 'sonner'
import { ApiError } from '@/api/client'
import { einvoice, einvoiceQueueOn, type EinvoiceCustomerOverride } from '@/api/einvoice'
import { BOOT } from '@/infrastructure/posBoot'

// [2027-01-02 Võ Hoàng] G9c — hàng chờ hoá đơn TRÊN MÁY (kế hoạch §4.3 "Hoá đơn điện tử khi mất kết nối", chốt Q4): shop nguồn `local` bật
// hàng chờ mà máy không tới được website lúc phát hành → giữ người mua + dòng bỏ ở máy (localStorage theo shop), có mạng lại gửi về hàng
// chờ của website (POST /einvoice/queue). Website quyết định: còn trong ngày bán → tự phát hành; qua mốc cuối ngày → hàng chờ kế toán.
// Gửi được / website từ chối hẳn (tắt hàng chờ, không có phiếu) → bỏ dòng; mất mạng / đơn chưa về website → giữ, lần sau gửi lại (đóng góp)

export type DeviceInvoice = {
  orderId: string
  code: string
  customer: EinvoiceCustomerOverride
  /** Có = dòng thu ngân đã bỏ (id dòng phiếu bán ở website); không có = website tính mặc định lúc phát hành. */
  excludedItemIds?: number[]
  excludedSkus?: string[]
  queuedAt: string
}

const key = (): string => `tgs_pos_einvoice_queue:${BOOT?.blogId ?? 0}`

function read(): DeviceInvoice[] {
  try {
    const v = JSON.parse(globalThis.localStorage?.getItem(key()) ?? '[]') as unknown
    return Array.isArray(v) ? (v as DeviceInvoice[]).filter((x) => x && typeof x.orderId === 'string') : []
  } catch {
    return []
  }
}

function write(list: DeviceInvoice[]): void {
  try {
    if (list.length) globalThis.localStorage?.setItem(key(), JSON.stringify(list))
    else globalThis.localStorage?.removeItem(key())
  } catch {
    /* bộ nhớ trình duyệt đầy / bị chặn: không làm hỏng luồng bán */
  }
}

/** Hoá đơn đang nằm ở hàng chờ trên máy. */
export function deviceInvoices(): DeviceInvoice[] {
  return read()
}

/** Xếp (hoặc thay) hoá đơn của một đơn vào hàng chờ trên máy. */
export function queueOnDevice(e: Omit<DeviceInvoice, 'queuedAt'>): void {
  write([...read().filter((x) => x.orderId !== e.orderId), { ...e, queuedAt: new Date().toISOString() }])
}

export type FlushResult = { sent: DeviceInvoice[]; kept: DeviceInvoice[]; dropped: { item: DeviceInvoice; message: string }[] }

let flushing: Promise<FlushResult> | null = null

/** Gửi hàng chờ trên máy về website (một lượt tại một thời điểm). Mất mạng thì dừng, giữ nguyên phần còn lại. */
export function flushDeviceQueue(): Promise<FlushResult> {
  if (flushing) return flushing
  flushing = (async () => {
    const out: FlushResult = { sent: [], kept: [], dropped: [] }
    const list = read()
    for (let i = 0; i < list.length; i++) {
      const item = list[i]!
      try {
        await einvoice.queue({
          orderId: item.orderId,
          customer: item.customer,
          ...(item.excludedItemIds ? { excludedItemIds: item.excludedItemIds } : {}),
          excludedSkus: item.excludedSkus ?? [],
        })
        out.sent.push(item)
      } catch (e) {
        const err = e instanceof ApiError ? e : null
        if (!err || err.status === 0 || err.status >= 500 || err.status === 401 || err.code === 'EINVOICE_NOT_MIRRORED') {
          out.kept.push(item)
          if (!err || err.status === 0) {
            out.kept.push(...list.slice(i + 1))
            break
          }
        } else {
          out.dropped.push({ item, message: err.message })
        }
      }
    }
    const done = new Set([...out.sent, ...out.dropped.map((d) => d.item)].map((x) => x.orderId))
    write(read().filter((x) => !done.has(x.orderId)))
    return out
  })().finally(() => {
    flushing = null
  })
  return flushing
}

/** Báo kết quả một lượt gửi (đã gửi → thông tin; bị từ chối hẳn → cảnh báo để thu ngân gửi lại ở màn gửi thuế). */
export function reportFlush(r: FlushResult): void {
  if (r.sent.length) toast.info(`Đã gửi ${r.sent.length} hoá đơn chờ trên máy về website — website phát hành theo hàng chờ.`)
  for (const d of r.dropped) toast.warning(`Đơn ${d.item.code}: website không nhận hoá đơn chờ — ${d.message}`)
}

/** Chạy nền: gửi ngay, khi trình duyệt báo có mạng, và mỗi phút. Trả hàm dừng. Shop không bật hàng chờ → không làm gì. */
export function startDeviceQueue(everyMs = 60_000): () => void {
  if (!einvoiceQueueOn()) return () => undefined
  const run = () => {
    if (read().length) void flushDeviceQueue().then(reportFlush, () => undefined)
  }
  run()
  const timer = setInterval(run, everyMs)
  globalThis.addEventListener?.('online', run)
  return () => {
    clearInterval(timer)
    globalThis.removeEventListener?.('online', run)
  }
}
