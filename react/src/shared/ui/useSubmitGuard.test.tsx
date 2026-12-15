import { act, renderHook } from '@testing-library/react'
import { expect, it, vi } from 'vitest'
import { useSubmitGuard } from './useSubmitGuard'

it('blocks submits in the same tick and allows retry after failure', async () => {
  const { result } = renderHook(useSubmitGuard)
  const save = vi.fn().mockRejectedValueOnce(new Error('conflict')).mockResolvedValue(undefined)
  await act(async () => {
    const first = result.current.run(save)
    await result.current.run(save)
    await expect(first).rejects.toThrow('conflict')
  })
  expect(save).toHaveBeenCalledTimes(1)
  expect(result.current.busy).toBe(false)
  await act(() => result.current.run(save))
  expect(save).toHaveBeenCalledTimes(2)
})
