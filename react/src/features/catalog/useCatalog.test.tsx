import 'fake-indexeddb/auto'
import { act, renderHook, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import type { PropsWithChildren } from 'react'
import { beforeEach, expect, it, vi } from 'vitest'
import { useCatalogSearch, useStock } from '@/api/hooks'
import { useSession } from '@/api/session'
import { useCatalog } from './useCatalog'
import type { CatalogSnapshot } from '@/api/types'

const { get } = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@/api/client', () => ({ api: { get } }))
vi.mock('@/application/useBootstrap', () => ({ useBootstrap: () => ({ data: { catalogVersion: 'v1' } }) }))
vi.mock('@/infrastructure/posBoot', () => ({ BOOT: { blogId: 8 } }))

beforeEach(() => { get.mockReset() })

it('hides the previous branch catalog while loading an identical version in a new branch', async () => {
  const snapshot = { version: 'v1', cursor: 'v1', items: [] } satisfies CatalogSnapshot
  let resolve!: (snapshot: CatalogSnapshot) => void
  const pending = new Promise<CatalogSnapshot>(done => { resolve = done })
  get.mockResolvedValueOnce(snapshot).mockReturnValueOnce(pending)
  useSession.setState({ branchCode: 'SHOP-A' })
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  const wrapper = ({ children }: PropsWithChildren) => <QueryClientProvider client={client}>{children}</QueryClientProvider>
  const { result } = renderHook(useCatalog, { wrapper })
  await waitFor(() => expect(result.current.isSuccess).toBe(true))
  act(() => useSession.setState({ branchCode: 'SHOP-B' }))
  expect(result.current.data).toBeUndefined()
  await waitFor(() => expect(get).toHaveBeenLastCalledWith('/pos/catalog/snapshot', undefined, expect.any(AbortSignal)))
  await act(async () => resolve(snapshot))
  await waitFor(() => expect(result.current.isSuccess).toBe(true))
})

it.each([
  ['stock', () => useStock(['A'])],
  ['search', () => useCatalogSearch('A')],
] as const)('does not show stock or price lookup from the previous branch in %s', async (_name, hook) => {
  get.mockResolvedValueOnce([{ sku: 'A', available: 7, price: 1000 }])
    .mockImplementationOnce(() => new Promise(() => {}))
  useSession.setState({ branchCode: 'SHOP-A' })
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  const wrapper = ({ children }: PropsWithChildren) => <QueryClientProvider client={client}>{children}</QueryClientProvider>
  const { result } = renderHook(() => hook().data, { wrapper })
  await waitFor(() => expect(result.current).toHaveLength(1))
  act(() => useSession.setState({ branchCode: 'SHOP-B' }))
  expect(result.current).toBeUndefined()
  await waitFor(() => expect(get).toHaveBeenCalledTimes(2))
})
