// [2026-12-23] G1: bootstrap kế toán gửi về bị lớp kiểm api/inbound từ chối → máy dùng bản lưu cùng ngày (bán dự phòng), không lưu bản sai.
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { renderHook, waitFor } from '@testing-library/react'
import type { PropsWithChildren } from 'react'
import { beforeEach, expect, it, vi } from 'vitest'
import { useSession } from '@/api/session'
import { useBootstrap } from './useBootstrap'

const mocks = vi.hoisted(() => ({ get: vi.fn(), save: vi.fn(), load: vi.fn(), noteSuccess: vi.fn(), setActive: vi.fn() }))

vi.mock('@/api/client', async (importOriginal) => ({ ...(await importOriginal<typeof import('@/api/client')>()), api: { get: mocks.get } }))
vi.mock('@/infrastructure/posBoot', () => ({ BOOT: { branchCode: 'SHOP-A', blogId: 12, wpUserId: 34 } }))
vi.mock('@/infrastructure/bootSnapshot', () => ({ loadBootSnapshot: mocks.load, saveBootSnapshot: mocks.save }))
vi.mock('./fallbackStore', () => ({
  useFallback: { getState: () => ({ active: false, setActive: mocks.setActive, noteSuccess: mocks.noteSuccess }) },
}))

beforeEach(() => {
  vi.resetAllMocks()
  useSession.setState({ branchCode: 'SHOP-A', user: { id: 'cashier', name: 'Cashier', roles: [] } })
})

function render() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  const wrapper = ({ children }: PropsWithChildren) => <QueryClientProvider client={client}>{children}</QueryClientProvider>
  return renderHook(useBootstrap, { wrapper })
}

it('bootstrap bị từ chối (POS-API-IMPLAUSIBLE): dùng bản lưu tốt gần nhất, bật dự phòng, không ghi đè bản lưu', async () => {
  const { ApiError } = await import('@/api/client')
  const saved = { branch: { code: 'SHOP-A' }, paymentMethods: [] }
  mocks.get.mockRejectedValueOnce(new ApiError(502, { code: 'POS-API-IMPLAUSIBLE', message: '' }, 'trace-1'))
  mocks.load.mockResolvedValueOnce(saved)
  const { result } = render()
  await waitFor(() => expect(result.current.data).toEqual(saved))
  expect(mocks.setActive).toHaveBeenCalledExactlyOnceWith(true)
  expect(mocks.save).not.toHaveBeenCalled()
  expect(mocks.noteSuccess).not.toHaveBeenCalled()
})

it('bootstrap bị từ chối mà chưa có bản lưu: báo lỗi (không dùng dữ liệu sai)', async () => {
  const { ApiError } = await import('@/api/client')
  mocks.get.mockRejectedValueOnce(new ApiError(502, { code: 'POS-API-BAD_RESPONSE', message: '' }))
  mocks.load.mockResolvedValueOnce(null)
  const { result } = render()
  await waitFor(() => expect(result.current.isError).toBe(true))
  expect(result.current.error).toMatchObject({ code: 'POS-API-BAD_RESPONSE' })
  expect(mocks.save).not.toHaveBeenCalled()
})
