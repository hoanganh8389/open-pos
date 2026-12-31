// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 7: hộp thoại đổi mật khẩu ngay trên POS (3 ô), thay link sang hồ sơ WP (đóng góp)
import { useState } from 'react'
import { toast } from 'sonner'
import { ApiError } from '@/api/client'
import { mePassword, validatePasswordChange, type PasswordErrors, type PasswordField, type PasswordInput } from '@/api/mePassword'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

// Luật (7b-A) kiểm ngay ở máy bán, WP kiểm lại + kiểm mật khẩu hiện tại. Đổi xong (7a-A): máy này vẫn đăng nhập, các phiên khác
// của người dùng bị đăng xuất. Lỗi báo tại ô (WP trả details.field), lỗi chung (429, mạng) báo dưới form.

const EMPTY: PasswordInput = { current: '', next: '', confirm: '' }

const FIELDS: { key: PasswordField; label: string; autoComplete: string }[] = [
  { key: 'current', label: 'Mật khẩu hiện tại', autoComplete: 'current-password' },
  { key: 'next', label: 'Mật khẩu mới', autoComplete: 'new-password' },
  { key: 'confirm', label: 'Nhập lại mật khẩu mới', autoComplete: 'new-password' },
]

type Props = { open: boolean; onOpenChange: (open: boolean) => void }

export function ChangePasswordDialog({ open, onOpenChange }: Props) {
  const [values, setValues] = useState<PasswordInput>(EMPTY)
  const [errors, setErrors] = useState<PasswordErrors>({})
  const [formError, setFormError] = useState('')
  const [busy, setBusy] = useState(false)

  function reset() {
    setValues(EMPTY)
    setErrors({})
    setFormError('')
    setBusy(false)
  }

  async function submit() {
    const e = validatePasswordChange(values)
    setErrors(e)
    setFormError('')
    if (Object.keys(e).length > 0) return
    setBusy(true)
    try {
      const r = await mePassword.change(values.current, values.next)
      toast.success(r.message || 'Đã đổi mật khẩu.')
      reset()
      onOpenChange(false)
    } catch (err) {
      setBusy(false)
      const msg = err instanceof ApiError ? err.serverMessage || err.message : 'Không đổi được mật khẩu'
      const field = err instanceof ApiError ? (err.details as { field?: unknown } | undefined)?.field : undefined
      if (field === 'current' || field === 'next') setErrors({ [field]: msg })
      else setFormError(msg)
    }
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(o) => {
        if (busy) return
        if (!o) reset()
        onOpenChange(o)
      }}
    >
      <DialogContent className="sm:max-w-sm">
        <DialogHeader>
          <DialogTitle>Đổi mật khẩu</DialogTitle>
          <DialogDescription>Mật khẩu dùng chung cho mọi cửa hàng và trang quản trị.</DialogDescription>
        </DialogHeader>
        <form
          className="space-y-3"
          noValidate
          onSubmit={(ev) => {
            ev.preventDefault()
            void submit()
          }}
        >
          {FIELDS.map((f) => {
            const id = `pos-pw-${f.key}`
            const err = errors[f.key]
            return (
              <div key={f.key} className="space-y-1.5">
                <Label htmlFor={id}>{f.label}</Label>
                <Input
                  id={id}
                  type="password"
                  autoComplete={f.autoComplete}
                  autoFocus={f.key === 'current'}
                  value={values[f.key]}
                  aria-invalid={err ? true : undefined}
                  aria-describedby={err ? `${id}-err` : undefined}
                  onChange={(ev) => {
                    const v = ev.target.value
                    setValues((s) => ({ ...s, [f.key]: v }))
                    if (err) setErrors((s) => ({ ...s, [f.key]: undefined }))
                  }}
                />
                {err && <p id={`${id}-err`} className="text-xs text-destructive">{err}</p>}
              </div>
            )
          })}
          {formError && <p role="alert" className="text-sm text-destructive">{formError}</p>}
          <DialogFooter>
            <Button type="button" variant="outline" disabled={busy} onClick={() => { reset(); onOpenChange(false) }}>Huỷ</Button>
            <Button type="submit" disabled={busy}>{busy ? 'Đang đổi…' : 'Đổi mật khẩu'}</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
