// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 7: kiểm hộp thoại đổi mật khẩu trên POS (đóng góp)
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { validatePasswordChange } from '@/api/mePassword'
import { resetFakePassword } from '@/mocks/handlers/group-b/wpPassword'
import { server } from '@/mocks/node'
import { ChangePasswordDialog } from './ChangePasswordDialog'

const toastSuccess = vi.fn()
vi.mock('sonner', () => ({ toast: { success: (m: string) => toastSuccess(m), error: vi.fn() } }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetFakePassword('matkhau123')
  toastSuccess.mockReset()
})
afterEach(() => server.resetHandlers())

const fill = (label: string, v: string) => fireEvent.change(screen.getByLabelText(label), { target: { value: v } })
const submit = () => fireEvent.click(screen.getByRole('button', { name: 'Đổi mật khẩu' }))

function renderDialog() {
  const onOpenChange = vi.fn()
  render(<ChangePasswordDialog open onOpenChange={onOpenChange} />)
  return onOpenChange
}

describe('validatePasswordChange — luật 7b-A', () => {
  it('đủ ô, mới ≥ 8 ký tự, khác cũ, hai ô khớp', () => {
    expect(validatePasswordChange({ current: '', next: '', confirm: '' })).toEqual({
      current: 'Nhập mật khẩu hiện tại', next: 'Mật khẩu mới cần ít nhất 8 ký tự', confirm: 'Nhập lại mật khẩu mới',
    })
    expect(validatePasswordChange({ current: 'cu123456', next: 'cu123456', confirm: 'cu123456' })).toEqual({ next: 'Mật khẩu mới phải khác mật khẩu hiện tại' })
    expect(validatePasswordChange({ current: 'cu123456', next: 'moi12345', confirm: 'moi1234' })).toEqual({ confirm: 'Hai ô mật khẩu mới không khớp' })
    expect(validatePasswordChange({ current: 'cu123456', next: 'mậtkhẩu', confirm: 'mậtkhẩu' }).next).toBe('Mật khẩu mới cần ít nhất 8 ký tự')
    expect(validatePasswordChange({ current: 'cu123456', next: 'moi12345', confirm: 'moi12345' })).toEqual({})
  })
})

describe('ChangePasswordDialog', () => {
  it('3 ô mật khẩu + dòng nhắc dùng chung mọi cửa hàng', () => {
    renderDialog()
    for (const l of ['Mật khẩu hiện tại', 'Mật khẩu mới', 'Nhập lại mật khẩu mới']) expect(screen.getByLabelText(l)).toHaveAttribute('type', 'password')
    expect(screen.getByText('Mật khẩu dùng chung cho mọi cửa hàng và trang quản trị.')).toBeInTheDocument()
  })

  it('sai luật → báo tại ô, không gọi máy chủ', async () => {
    const onOpenChange = renderDialog()
    fill('Mật khẩu hiện tại', 'matkhau123')
    fill('Mật khẩu mới', 'ngan')
    fill('Nhập lại mật khẩu mới', 'khac')
    submit()
    expect(await screen.findByText('Mật khẩu mới cần ít nhất 8 ký tự')).toBeInTheDocument()
    expect(screen.getByText('Hai ô mật khẩu mới không khớp')).toBeInTheDocument()
    expect(screen.getByLabelText('Mật khẩu mới')).toHaveAttribute('aria-invalid', 'true')
    expect(onOpenChange).not.toHaveBeenCalled()
  })

  it('mật khẩu hiện tại sai → máy chủ báo tại ô hiện tại', async () => {
    renderDialog()
    fill('Mật khẩu hiện tại', 'sai-roi-123')
    fill('Mật khẩu mới', 'moi-12345')
    fill('Nhập lại mật khẩu mới', 'moi-12345')
    submit()
    expect(await screen.findByText('Mật khẩu hiện tại không đúng')).toBeInTheDocument()
    expect(screen.getByLabelText('Mật khẩu hiện tại')).toHaveAttribute('aria-invalid', 'true')
  })

  it('đổi được → báo thành công, đóng hộp', async () => {
    const onOpenChange = renderDialog()
    fill('Mật khẩu hiện tại', 'matkhau123')
    fill('Mật khẩu mới', 'moi-12345')
    fill('Nhập lại mật khẩu mới', 'moi-12345')
    submit()
    await waitFor(() => expect(onOpenChange).toHaveBeenCalledWith(false))
    expect(toastSuccess).toHaveBeenCalledWith(expect.stringContaining('Đã đổi mật khẩu'))
  })

  it('sai 5 lần → khoá 15 phút, báo dưới form', async () => {
    renderDialog()
    fill('Mật khẩu mới', 'moi-12345')
    fill('Nhập lại mật khẩu mới', 'moi-12345')
    for (let i = 1; i <= 5; i++) {
      fill('Mật khẩu hiện tại', `sai-${i}-xxxx`)
      submit()
      if (i < 5) await screen.findByText('Mật khẩu hiện tại không đúng')
    }
    expect(await screen.findByRole('alert')).toHaveTextContent('Nhập sai quá nhiều lần. Thử lại sau 15 phút.')
  })
})
