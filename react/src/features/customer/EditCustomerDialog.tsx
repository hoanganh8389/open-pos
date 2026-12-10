// [2026-12-08 09:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-106: form "Sửa khách" trên máy bán, khi BH17 bật tính năng (đóng góp)
import { useState, type FormEvent } from 'react'
import { editCustomer, validateEditCustomer, type EditCustomerField, type EditCustomerResult } from '@/api/customerGateway'
import type { Customer } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

// Hộp dựng mới mỗi lần mở (bên gọi đặt key theo khách). SĐT chỉ hiện, không sửa (mã khách = SĐT, điểm tra theo SĐT). Ô để trống thì kế toán giữ giá trị cũ.

const FIELDS: { key: EditCustomerField; label: string; required?: boolean; inputMode?: 'numeric' | 'email'; placeholder?: string }[] = [
  { key: 'name', label: 'Tên khách', required: true },
  { key: 'email', label: 'Email', inputMode: 'email' },
  { key: 'address', label: 'Địa chỉ' },
  { key: 'taxCode', label: 'Mã số thuế', inputMode: 'numeric', placeholder: 'Nếu khách lấy hoá đơn công ty' },
]

type Props = {
  /** null = hộp đóng. */
  customer: Customer | null
  onClose: () => void
  onDone: (r: EditCustomerResult) => void
  /** Thay cho gọi thật (test). */
  submit?: typeof editCustomer
}

const valuesOf = (c: Customer | null): Record<EditCustomerField, string> => ({ name: c?.name ?? '', email: c?.email ?? '', address: c?.address ?? '', taxCode: c?.taxCode ?? '' })

export function EditCustomerDialog({ customer, onClose, onDone, submit = editCustomer }: Props) {
  const [values, setValues] = useState(() => valuesOf(customer))
  const [error, setError] = useState<{ field?: EditCustomerField; message: string } | null>(null)
  const [busy, setBusy] = useState(false)

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    if (busy || !customer) return
    const check = validateEditCustomer(values)
    if (!check.ok) {
      setError({ field: check.field, message: check.message })
      return
    }
    setBusy(true)
    setError(null)
    try {
      onDone(await submit(customer.id, check.value))
    } catch (err) {
      const details = (err as { details?: { field?: EditCustomerField } }).details
      setError({ field: details?.field, message: err instanceof Error ? err.message : String(err) })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open={!!customer} onOpenChange={(o) => !o && !busy && onClose()}>
      <DialogContent className="sm:max-w-md">
        <form onSubmit={(e) => void onSubmit(e)} className="grid gap-3" aria-label="Sửa khách">
          <DialogHeader>
            <DialogTitle>Sửa khách</DialogTitle>
            <DialogDescription>
              SĐT <span className="font-mono">{customer?.phone}</span> không đổi được. Ô để trống thì giữ thông tin cũ.
            </DialogDescription>
          </DialogHeader>
          {FIELDS.map((f) => (
            <div key={f.key} className="grid gap-1">
              <Label htmlFor={`edit-customer-${f.key}`}>
                {f.label}
                {f.required && <span className="text-destructive"> *</span>}
              </Label>
              <Input
                id={`edit-customer-${f.key}`}
                autoFocus={f.key === 'name' ? true : undefined}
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
              {busy ? 'Đang lưu…' : 'Lưu'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
