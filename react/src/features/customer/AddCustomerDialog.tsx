// [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — form "Thêm khách" trên máy bán, không cần đơn (đóng góp)
import { useState, type FormEvent } from 'react'
import { addCustomer, initialNewCustomer, validateNewCustomer, type AddCustomerResult, type NewCustomerField } from '@/api/customerGateway'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

// Form nhỏ: tên, SĐT (bắt buộc), địa chỉ, MST (nếu có). Gửi WP → khách có trong danh mục kế toán ngay (tìm được ở ô tìm khách).
// SĐT đã có khách → WP trả khách cũ (existed), máy bán báo "Khách đã có" và chọn khách đó, không tạo mới.

const FIELDS: { key: NewCustomerField; label: string; required?: boolean; inputMode?: 'tel' | 'numeric'; placeholder?: string }[] = [
  { key: 'name', label: 'Tên khách', required: true },
  { key: 'phone', label: 'Số điện thoại', required: true, inputMode: 'tel', placeholder: '0xxxxxxxxx' },
  { key: 'address', label: 'Địa chỉ' },
  { key: 'taxCode', label: 'Mã số thuế', inputMode: 'numeric', placeholder: 'Nếu khách lấy hoá đơn công ty' },
]

type Props = {
  open: boolean
  /** Chữ đang gõ ở ô tìm khách: là SĐT thì điền sẵn ô SĐT, không thì điền ô tên. */
  initial?: string
  onClose: () => void
  /** Đã có khách (mới tạo hoặc khách cũ) → chọn vào hoá đơn đang mở. */
  onDone: (r: AddCustomerResult) => void
  /** Thay cho gọi thật (test). */
  submit?: typeof addCustomer
}

export function AddCustomerDialog({ open, initial, onClose, onDone, submit = addCustomer }: Props) {
  const [values, setValues] = useState(() => initialNewCustomer(initial))
  const [error, setError] = useState<{ field?: NewCustomerField; message: string } | null>(null)
  const [busy, setBusy] = useState(false)

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    if (busy) return
    const check = validateNewCustomer(values)
    if (!check.ok) {
      setError({ field: check.field, message: check.message })
      return
    }
    setBusy(true)
    setError(null)
    try {
      onDone(await submit(check.value))
    } catch (err) {
      const details = (err as { details?: { field?: NewCustomerField } }).details
      setError({ field: details?.field, message: err instanceof Error ? err.message : String(err) })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={(o) => !o && !busy && onClose()}>
      <DialogContent className="sm:max-w-md">
        <form onSubmit={(e) => void onSubmit(e)} className="grid gap-3" aria-label="Thêm khách">
          <DialogHeader>
            <DialogTitle>Thêm khách</DialogTitle>
            <DialogDescription>Khách vào danh mục kế toán ngay, không cần đơn. SĐT đã có khách thì dùng khách cũ.</DialogDescription>
          </DialogHeader>
          {FIELDS.map((f) => (
            <div key={f.key} className="grid gap-1">
              <Label htmlFor={`add-customer-${f.key}`}>
                {f.label}
                {f.required && <span className="text-destructive"> *</span>}
              </Label>
              <Input
                id={`add-customer-${f.key}`}
                autoFocus={f.key === (values.name ? 'phone' : 'name') ? true : undefined}
                inputMode={f.inputMode}
                placeholder={f.placeholder}
                aria-invalid={error?.field === f.key || undefined}
                value={values[f.key]}
                disabled={busy}
                onChange={(e) => setValues((v) => ({ ...v, [f.key]: e.target.value }))}
              />
            </div>
          ))}
          {error && (
            <p role="alert" className="text-sm text-destructive">
              {error.message}
            </p>
          )}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose} disabled={busy}>
              Huỷ
            </Button>
            <Button type="submit" disabled={busy}>
              {busy ? 'Đang lưu…' : 'Lưu khách'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
