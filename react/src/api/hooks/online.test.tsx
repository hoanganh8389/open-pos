// [2026-12-31 Võ Hoàng] Gộp main→dev — NT-BH-145: đánh dấu đã xem phản hồi + chuông khi số phản hồi chưa xem tăng (đóng góp)
import { act, renderHook, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import type { PropsWithChildren } from 'react'
import { beforeEach, expect, it, vi } from 'vitest'
import { useOnlineBadge, useOnlineSeen } from './online'

const { request, post } = vi.hoisted(() => ({ request: vi.fn(), post: vi.fn() }))
vi.mock('../client', () => ({ api: { post }, request }))

beforeEach(() => {
  request.mockReset()
  post.mockReset()
})

function setup() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } })
  const wrapper = ({ children }: PropsWithChildren) => <QueryClientProvider client={client}>{children}</QueryClientProvider>
  return { client, wrapper }
}

const list = (feedback: number) => ({ data: [], meta: { newCount: 2, counts: { new: 2, feedback } } })

it('useOnlineSeen: POST /seen một lần, có Idempotency-Key, trả changed và làm mới danh sách đơn online', async () => {
  post.mockResolvedValueOnce({ data: { changed: true } })
  const { client, wrapper } = setup()
  const invalidate = vi.spyOn(client, 'invalidateQueries')
  const { result } = renderHook(() => useOnlineSeen(), { wrapper })
  let out: unknown
  await act(async () => { out = await result.current.mutateAsync({ id: 'ol 1' }) })
  expect(out).toEqual({ changed: true })
  expect(post).toHaveBeenCalledTimes(1)
  expect(post).toHaveBeenCalledWith('/pos/online-orders/ol%201/seen', {}, { idempotencyKey: expect.stringMatching(/^[0-9a-f-]{36}$/) })
  expect(invalidate).toHaveBeenCalledWith(expect.objectContaining({ queryKey: ['online'] }))
})

it('useOnlineBadge: chỉ báo khi số phản hồi chưa xem TĂNG (lần tải đầu không báo), trả số đơn Mới', async () => {
  request.mockResolvedValueOnce(list(1))
  const onUp = vi.fn()
  const { client, wrapper } = setup()
  const { result } = renderHook(() => useOnlineBadge(true, onUp), { wrapper })
  await waitFor(() => expect(result.current).toBe(2))
  expect(onUp).not.toHaveBeenCalled()

  request.mockResolvedValueOnce(list(3))
  await act(async () => { await client.refetchQueries({ queryKey: ['online'] }) })
  await waitFor(() => expect(onUp).toHaveBeenCalledWith(2))

  request.mockResolvedValueOnce(list(1))
  await act(async () => { await client.refetchQueries({ queryKey: ['online'] }) })
  expect(onUp).toHaveBeenCalledTimes(1)
})
