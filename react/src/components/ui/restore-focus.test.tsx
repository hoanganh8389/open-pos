import { useRef, useState } from 'react'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { Button } from './button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from './dialog'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogTitle, AlertDialogDescription } from './alert-dialog'

// Trả focus khi đóng hộp mở có điều khiển (không có Trigger): bật theo hộp, không giành focus màn đã chủ động đặt.

function Host({ restoreFocus, moveTo }: { restoreFocus?: boolean; moveTo?: boolean }) {
  const [open, setOpen] = useState(false)
  const other = useRef<HTMLInputElement>(null)
  return (
    <>
      <input aria-label="Ô tìm hàng" ref={other} />
      <Button onClick={() => setOpen(true)}>Mở</Button>
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent
          restoreFocus={restoreFocus}
          onCloseAutoFocus={(e) => {
            if (!moveTo) return
            e.preventDefault()
            other.current?.focus()
          }}
        >
          <DialogTitle>Hộp</DialogTitle>
          <DialogDescription>Nội dung</DialogDescription>
        </DialogContent>
      </Dialog>
    </>
  )
}

async function openThenEscape() {
  const opener = screen.getByRole('button', { name: 'Mở' })
  opener.focus()
  fireEvent.click(opener)
  const dialog = await screen.findByRole('dialog')
  await waitFor(() => expect(dialog.contains(document.activeElement)).toBe(true))
  fireEvent.keyDown(document.activeElement!, { key: 'Escape' })
  await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  return opener
}

describe('restoreFocus của Dialog / AlertDialog', () => {
  it('bật: đóng bằng Esc → focus về nút đã mở', async () => {
    render(<Host restoreFocus />)
    const opener = await openThenEscape()
    await waitFor(() => expect(document.activeElement).toBe(opener))
  })

  it('tắt (mặc định, như màn bán): không tự đặt focus về nút mở', async () => {
    render(<Host />)
    const opener = await openThenEscape()
    await new Promise((r) => setTimeout(r, 20))
    expect(document.activeElement).not.toBe(opener)
  })

  it('bật nhưng màn tự đặt focus ở onCloseAutoFocus (preventDefault) → giữ chỗ màn chọn', async () => {
    render(<Host restoreFocus moveTo />)
    await openThenEscape()
    await new Promise((r) => setTimeout(r, 20))
    expect(document.activeElement).toBe(screen.getByLabelText('Ô tìm hàng'))
  })

  it('AlertDialog bật restoreFocus: Huỷ → focus về nút đã mở', async () => {
    function AlertHost() {
      const [open, setOpen] = useState(false)
      return (
        <>
          <Button onClick={() => setOpen(true)}>Xoá</Button>
          <AlertDialog open={open} onOpenChange={setOpen}>
            <AlertDialogContent restoreFocus>
              <AlertDialogTitle>Xoá dòng?</AlertDialogTitle>
              <AlertDialogDescription>Không hoàn tác.</AlertDialogDescription>
              <AlertDialogCancel>Huỷ</AlertDialogCancel>
            </AlertDialogContent>
          </AlertDialog>
        </>
      )
    }
    render(<AlertHost />)
    const opener = screen.getByRole('button', { name: 'Xoá' })
    opener.focus()
    fireEvent.click(opener)
    fireEvent.click(await screen.findByRole('button', { name: 'Huỷ' }))
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    await waitFor(() => expect(document.activeElement).toBe(opener))
  })
})
