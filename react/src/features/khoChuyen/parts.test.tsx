import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { expect, it, vi } from 'vitest'
import { AskDialog } from './parts'

it('blocks duplicate submit and dismissal while confirming, then allows retry after failure', async () => {
  let fail: (error: Error) => void = () => {}
  const onConfirm = vi.fn()
    .mockImplementationOnce(() => new Promise<void>((_, reject) => { fail = reject }))
    .mockResolvedValueOnce(undefined)
  const onClose = vi.fn()

  render(<AskDialog options={{
    title: 'Confirm transfer', message: 'Review transfer', confirmLabel: 'Confirm', passwordLabel: 'Password',
  }} onConfirm={onConfirm} onClose={onClose} />)

  const password = screen.getByLabelText('Password')
  fireEvent.change(password, { target: { value: 'example' } })
  const button = screen.getByRole('button', { name: 'Confirm' })
  const form = button.closest('form')!
  act(() => {
    fireEvent.submit(form)
    fireEvent.submit(form)
    fireEvent.keyDown(document.activeElement!, { key: 'Escape' })
  })
  expect(onConfirm).toHaveBeenCalledOnce()
  expect(onClose).not.toHaveBeenCalled()
  expect(password).toBeDisabled()
  fireEvent.keyDown(document.activeElement!, { key: 'Escape' })
  expect(onClose).not.toHaveBeenCalled()

  await act(async () => fail(new Error('Try again')))
  expect(screen.getByRole('alert')).toHaveTextContent('Try again')
  expect(password).toHaveValue('example')
  expect(button).toBeEnabled()

  fireEvent.click(button)
  await waitFor(() => expect(onClose).toHaveBeenCalledOnce())
  expect(onConfirm).toHaveBeenCalledTimes(2)
})
