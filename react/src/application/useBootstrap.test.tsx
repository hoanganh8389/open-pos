import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, renderHook, waitFor } from '@testing-library/react'
import type { PropsWithChildren } from 'react'
import { beforeEach, expect, it, vi } from 'vitest'
import { useSession } from '@/api/session'
import { useBootstrap } from './useBootstrap'

const mocks = vi.hoisted(() => ({
  get: vi.fn(),
  save: vi.fn(),
  load: vi.fn(),
  noteSuccess: vi.fn(),
  setActive: vi.fn(),
}))

vi.mock('@/api/client', () => ({ ApiError: class extends Error {}, api: { get: mocks.get } }))
vi.mock('@/infrastructure/posBoot', () => ({ BOOT: { branchCode: 'SHOP-A', blogId: 12, wpUserId: 34 } }))
vi.mock('@/infrastructure/bootSnapshot', () => ({ loadBootSnapshot: mocks.load, saveBootSnapshot: mocks.save }))
vi.mock('./fallbackStore', () => ({
  useFallback: { getState: () => ({ active: false, setActive: mocks.setActive, noteSuccess: mocks.noteSuccess }) },
}))

function deferred<T>() {
  let resolve!: (value: T) => void
  const promise = new Promise<T>(done => { resolve = done })
  return { promise, resolve }
}

function bootstrap() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  const wrapper = ({ children }: PropsWithChildren) => (
    <QueryClientProvider client={client}>{children}</QueryClientProvider>
  )
  return renderHook(useBootstrap, { wrapper })
}

beforeEach(() => {
  vi.resetAllMocks()
  useSession.setState({ branchCode: 'SHOP-A', user: { id: 'cashier', name: 'Cashier', roles: [] } })
})

it('discards an in-flight response when the branch changes', async () => {
  const reply = deferred<object>()
  mocks.get.mockReturnValueOnce(reply.promise).mockImplementation(() => new Promise(() => {}))
  const { result } = bootstrap()
  await waitFor(() => expect(mocks.get).toHaveBeenCalledOnce())
  act(() => useSession.setState({ branchCode: 'SHOP-B' }))
  await waitFor(() => expect(mocks.get).toHaveBeenCalledTimes(2))
  await act(async () => reply.resolve({ branch: { code: 'SHOP-A' } }))
  expect(result.current.data).toBeUndefined()
  expect(mocks.save).not.toHaveBeenCalled()
  expect(mocks.noteSuccess).not.toHaveBeenCalled()
  expect(mocks.load).not.toHaveBeenCalled()
})

it('does not activate fallback when the operator signs out during the disk read', async () => {
  const snapshot = deferred<object>()
  mocks.get.mockRejectedValueOnce(new Error('offline')).mockImplementation(() => new Promise(() => {}))
  mocks.load.mockReturnValueOnce(snapshot.promise)
  const { result } = bootstrap()
  await waitFor(() => expect(mocks.load).toHaveBeenCalledOnce())
  act(() => useSession.getState().signOut())
  await waitFor(() => expect(mocks.get).toHaveBeenCalledTimes(2))
  await act(async () => snapshot.resolve({ branch: { code: 'SHOP-A' } }))
  expect(mocks.setActive).not.toHaveBeenCalled()
  expect(result.current.data).toBeUndefined()
})

it('continues to publish and save the current branch response', async () => {
  const current = { branch: { code: 'SHOP-A' } }
  mocks.get.mockResolvedValueOnce(current)
  const { result } = bootstrap()
  await waitFor(() => expect(result.current.data).toEqual(current))
  expect(mocks.save).toHaveBeenCalledExactlyOnceWith({ branch: 'SHOP-A', user: 'cashier', wordpress: '12:34' }, current, expect.any(String))
  expect(mocks.noteSuccess).toHaveBeenCalledOnce()
})

it('loads fresh permissions when another operator signs into the same branch', async () => {
  const other = deferred<object>()
  mocks.get.mockResolvedValueOnce({ manualPromo: true }).mockReturnValueOnce(other.promise)
  const { result } = bootstrap()
  await waitFor(() => expect(result.current.data?.manualPromo).toBe(true))
  act(() => useSession.setState({ user: { id: 'next', name: 'Next', roles: [] } }))
  expect(result.current.data).toBeUndefined()
  await act(async () => other.resolve({ manualPromo: false }))
  await waitFor(() => expect(result.current.data?.manualPromo).toBe(false))
})

it('recovers the WordPress operator snapshot before the accounting session is restored', async () => {
  useSession.getState().signOut()
  const current = { branch: { code: 'SHOP-A' } }
  mocks.get.mockRejectedValueOnce(new Error('offline'))
  mocks.load.mockResolvedValueOnce(current)
  const { result } = bootstrap()
  await waitFor(() => expect(result.current.data).toEqual(current))
  expect(mocks.load).toHaveBeenCalledExactlyOnceWith({ branch: 'SHOP-A', user: null, wordpress: '12:34' }, expect.any(String))
  expect(mocks.setActive).toHaveBeenCalledExactlyOnceWith(true)
})
