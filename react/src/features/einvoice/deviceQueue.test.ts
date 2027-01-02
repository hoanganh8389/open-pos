import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from '@/api/client'

// [2027-01-02 Võ Hoàng] G9c — hàng chờ hoá đơn trên máy: giữ khi mất mạng / đơn chưa về website, bỏ khi gửi được hoặc website từ chối hẳn (đóng góp)
const queue = vi.fn()
vi.mock('@/api/einvoice', () => ({
  einvoice: { queue: (b: unknown) => queue(b) },
  einvoiceQueueOn: () => true,
}))
vi.mock('sonner', () => ({ toast: { info: vi.fn(), warning: vi.fn() } }))

const { deviceInvoices, flushDeviceQueue, queueOnDevice } = await import('./deviceQueue')

const add = (id: string, extra: Record<string, unknown> = {}) =>
  queueOnDevice({ orderId: id, code: `HD-${id}`, customer: { name: 'A' } as never, excludedSkus: [], ...extra })

describe('hàng chờ hoá đơn trên máy (G9c)', () => {
  beforeEach(() => {
    localStorage.clear()
    queue.mockReset()
  })

  it('xếp cùng đơn hai lần → một dòng (dòng sau thay dòng trước)', () => {
    add('o1')
    add('o1', { excludedItemIds: [5] })
    expect(deviceInvoices()).toHaveLength(1)
    expect(deviceInvoices()[0]!.excludedItemIds).toEqual([5])
  })

  it('gửi được → bỏ khỏi máy; thân gửi mang dòng bỏ khi có', async () => {
    add('o1', { excludedItemIds: [7] })
    add('o2')
    queue.mockResolvedValue({ queued: true, status: 'auto' })
    const r = await flushDeviceQueue()
    expect(r.sent.map((x) => x.orderId)).toEqual(['o1', 'o2'])
    expect(queue.mock.calls[0]![0]).toMatchObject({ orderId: 'o1', excludedItemIds: [7], excludedSkus: [] })
    expect(queue.mock.calls[1]![0]).not.toHaveProperty('excludedItemIds')
    expect(deviceInvoices()).toEqual([])
  })

  it('mất mạng → dừng, giữ nguyên mọi dòng', async () => {
    add('o1')
    add('o2')
    queue.mockRejectedValue(new ApiError(0, { code: 'NETWORK_ERROR', message: 'x' }))
    const r = await flushDeviceQueue()
    expect(queue).toHaveBeenCalledTimes(1)
    expect(r.kept.map((x) => x.orderId)).toEqual(['o1', 'o2'])
    expect(deviceInvoices()).toHaveLength(2)
  })

  it('đơn chưa về website → giữ; shop tắt hàng chờ → bỏ (báo thu ngân gửi lại)', async () => {
    add('o1')
    add('o2')
    queue
      .mockRejectedValueOnce(new ApiError(409, { code: 'EINVOICE_NOT_MIRRORED', message: 'chưa về' }))
      .mockRejectedValueOnce(new ApiError(409, { code: 'EINVOICE_QUEUE_OFF', message: 'tắt' }))
    const r = await flushDeviceQueue()
    expect(r.kept.map((x) => x.orderId)).toEqual(['o1'])
    expect(r.dropped.map((x) => x.item.orderId)).toEqual(['o2'])
    expect(deviceInvoices().map((x) => x.orderId)).toEqual(['o1'])
  })
})
