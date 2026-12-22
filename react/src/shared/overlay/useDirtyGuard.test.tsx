import { useState } from 'react'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { DIRTY_CLOSE_TITLE, useDirtyGuard } from './useDirtyGuard'

// Vòng đời đóng hộp có form: Esc, nút X, Huỷ, hộp hỏi lồng, khoá khi đang ghi, trả focus về nút mở.

function FormDialog({ onClose, busy = false }: { onClose: () => void; busy?: boolean }) {
  const [text, setText] = useState('')
  const guard = useDirtyGuard({ dirty: text !== '', onClose, isBusy: () => busy })
  return (
    <Dialog open onOpenChange={guard.onOpenChange}>
      <DialogContent restoreFocus>
        <DialogTitle>Phiếu thử</DialogTitle>
        <DialogDescription>Hộp có form</DialogDescription>
        <Input aria-label="Ghi chú" value={text} onChange={(e) => setText(e.target.value)} />
        <Button onClick={guard.requestClose}>Huỷ form</Button>
        {guard.dialog}
      </DialogContent>
    </Dialog>
  )
}

function Host({ busy }: { busy?: boolean }) {
  const [open, setOpen] = useState(false)
  return (
    <>
      <Button onClick={() => setOpen(true)}>Mở phiếu</Button>
      {open && <FormDialog busy={busy} onClose={() => setOpen(false)} />}
    </>
  )
}

const escape = (el: Element = document.activeElement ?? document.body) => fireEvent.keyDown(el, { key: 'Escape', code: 'Escape' })

describe('useDirtyGuard', () => {
  it('form chưa sửa: Esc đóng ngay, focus về nút mở', async () => {
    render(<Host />)
    const opener = screen.getByRole('button', { name: 'Mở phiếu' })
    opener.focus()
    fireEvent.click(opener)
    const dialog = await screen.findByRole('dialog', { name: 'Phiếu thử' })
    await waitFor(() => expect(dialog.contains(document.activeElement)).toBe(true))
    escape()
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    await waitFor(() => expect(document.activeElement).toBe(opener))
  })

  it('form đã sửa: Esc hỏi lại; Esc ở hộp hỏi chỉ đóng hộp hỏi, giữ bản nháp', async () => {
    render(<Host />)
    fireEvent.click(screen.getByRole('button', { name: 'Mở phiếu' }))
    const input = await screen.findByLabelText('Ghi chú')
    fireEvent.change(input, { target: { value: 'đang soạn' } })
    escape(input)
    const ask = await screen.findByRole('alertdialog', { name: DIRTY_CLOSE_TITLE })
    // Nút an toàn nhận focus trước: Enter ngay = tiếp tục sửa.
    await waitFor(() => expect(document.activeElement).toHaveTextContent('Tiếp tục sửa'))
    escape(ask)
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    expect(screen.getByRole('dialog', { name: 'Phiếu thử' })).toBeInTheDocument()
    expect(screen.getByLabelText('Ghi chú')).toHaveValue('đang soạn')
    // Focus quay lại ô đang soạn, vẫn nằm trong hộp form.
    await waitFor(() => expect(document.activeElement).toBe(screen.getByLabelText('Ghi chú')))
  })

  it('"Tiếp tục sửa" giữ form, "Bỏ thay đổi" đóng form', async () => {
    const onClose = vi.fn()
    render(<FormDialog onClose={onClose} />)
    fireEvent.change(screen.getByLabelText('Ghi chú'), { target: { value: 'x' } })
    fireEvent.click(screen.getByRole('button', { name: 'Huỷ form' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Tiếp tục sửa' }))
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    expect(onClose).not.toHaveBeenCalled()

    fireEvent.click(screen.getByRole('button', { name: 'Close' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Bỏ thay đổi' }))
    expect(onClose).toHaveBeenCalledTimes(1)
  })

  it('đang ghi: Esc, X và Huỷ đều không đóng, không hỏi', async () => {
    const onClose = vi.fn()
    render(<FormDialog onClose={onClose} busy />)
    fireEvent.change(screen.getByLabelText('Ghi chú'), { target: { value: 'x' } })
    escape(screen.getByLabelText('Ghi chú'))
    fireEvent.click(screen.getByRole('button', { name: 'Close' }))
    fireEvent.click(screen.getByRole('button', { name: 'Huỷ form' }))
    await act(async () => {})
    expect(screen.queryByRole('alertdialog')).toBeNull()
    expect(onClose).not.toHaveBeenCalled()
  })

  it('beforeUnload chỉ gắn khi còn thay đổi', () => {
    function Page({ dirty }: { dirty: boolean }) {
      useDirtyGuard({ dirty, onClose: () => {}, beforeUnload: true })
      return null
    }
    const { rerender, unmount } = render(<Page dirty={false} />)
    const clean = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(clean)
    expect(clean.defaultPrevented).toBe(false)

    rerender(<Page dirty />)
    const dirty = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(dirty)
    expect(dirty.defaultPrevented).toBe(true)

    unmount()
    const after = new Event('beforeunload', { cancelable: true })
    window.dispatchEvent(after)
    expect(after.defaultPrevented).toBe(false)
  })
})
