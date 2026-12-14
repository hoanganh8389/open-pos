// [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — form "Thêm khách" trên máy bán, không cần đơn (đóng góp)
// [2026-12-09 Võ Hoàng] Gõ SĐT đã có khách → hộp hiện sẵn thông tin khách đó; BH17 bật "Sửa thông tin khách tại máy bán" thì sửa + lưu ngay
// trong hộp, tắt thì chỉ xem và "Chọn khách này" (chốt 09/12 mục 2, cả TGS và Ớt Chuông) (đóng góp)
import { useRef, useState, type FormEvent } from 'react'
import { normalizePhone } from '@tgs/pos-core'
import {
  addCustomer, editCustomer, findCustomerByPhone, initialNewCustomer, validateEditCustomer, validateNewCustomer,
  type AddCustomerResult, type EditCustomerField, type NewCustomerField,
} from '@/api/customerGateway'
import type { Customer } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

// Form nhỏ: tên, SĐT (bắt buộc), địa chỉ, MST (nếu có). Gửi WP → khách có trong danh mục kế toán ngay (tìm được ở ô tìm khách).
// SĐT đã có khách: hộp tra theo SĐT lúc gõ đủ số → điền sẵn tên / địa chỉ / MST / email của khách đó. SĐT không đổi được cho khách cũ
// (mã khách = SĐT); đổi ô SĐT sang số khác thì hộp về thêm khách mới. Lỡ không tra kịp, WP vẫn trả khách cũ (existed) như trước.

type Field = NewCustomerField | 'email'

const FIELDS: { key: Field; label: string; required?: boolean; inputMode?: 'tel' | 'numeric' | 'email'; placeholder?: string; existingOnly?: boolean }[] = [
  { key: 'phone', label: 'Số điện thoại', required: true, inputMode: 'tel', placeholder: '0xxxxxxxxx' },
  { key: 'name', label: 'Tên khách', required: true },
  { key: 'address', label: 'Địa chỉ' },
  { key: 'taxCode', label: 'Mã số thuế', inputMode: 'numeric', placeholder: 'Nếu khách lấy hoá đơn công ty' },
  { key: 'email', label: 'Email', inputMode: 'email', existingOnly: true },
]

const isFull = (p: string) => /^0\d{9}$/.test(p)
const fromCustomer = (c: Customer) => ({ name: c.name ?? '', address: c.address ?? '', taxCode: c.taxCode ?? '', email: c.email ?? '' })

type Props = {
  open: boolean
  /** Chữ đang gõ ở ô tìm khách: là SĐT thì điền ô SĐT, không thì điền ô tên. */
  initial?: string
  /** Khách đã có đúng SĐT đang gõ (ô tìm khách đã tra sẵn) → mở hộp ở chế độ khách cũ. */
  existing?: Customer | null
  /** BH17 bật "Sửa thông tin khách tại máy bán": khách cũ sửa được ngay trong hộp. */
  canEdit?: boolean
  onClose: () => void
  /** Đã có khách (mới tạo, khách cũ vừa sửa, hoặc chọn khách cũ) → chọn vào hoá đơn đang mở. */
  onDone: (r: AddCustomerResult) => void
  /** Thay cho gọi thật (test). */
  submit?: typeof addCustomer
  submitEdit?: typeof editCustomer
  lookup?: (phone: string) => Promise<Customer | null>
}

export function AddCustomerDialog({ open, initial, existing = null, canEdit = false, onClose, onDone, submit = addCustomer, submitEdit = editCustomer, lookup = findCustomerByPhone }: Props) {
  const [values, setValues] = useState<Record<Field, string>>(() => ({ ...initialNewCustomer(initial), email: '', ...(existing ? fromCustomer(existing) : {}) }))
  const [found, setFound] = useState<Customer | null>(existing)
  const [error, setError] = useState<{ field?: Field; message: string } | null>(null)
  const [busy, setBusy] = useState(false)
  const readOnly = !!found && !canEdit
  // SĐT đang gõ mới nhất — kết quả tra về muộn của số cũ thì bỏ.
  const latest = useRef('')

  function onPhoneChange(raw: string) {
    setValues((v) => ({ ...v, phone: raw }))
    const p = normalizePhone(raw)
    latest.current = p
    if (found && normalizePhone(found.phone) !== p) {
      // Rời khách cũ: xoá thông tin của khách đó, về thêm khách mới.
      setFound(null)
      setValues({ name: '', address: '', taxCode: '', email: '', phone: raw })
    }
    if (!isFull(p) || found?.phone === p) return
    void lookup(p)
      .then((c) => {
        if (!c || latest.current !== p) return
        setValues((v) => ({ ...v, ...fromCustomer(c) }))
        setFound(c)
        setError(null)
      })
      .catch(() => {}) // không tra được thì vẫn thêm như cũ (WP kiểm trùng)
  }

  function pick(c: Customer) {
    onDone({ customer: c, existed: true, source: 'ketoan', localSaved: false, message: `Đã chọn khách ${c.name} (${c.phone})` })
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    if (busy) return
    if (found && !canEdit) return pick(found)
    if (found) {
      const check = validateEditCustomer(values)
      if (!check.ok) return setError({ field: check.field, message: check.message })
      setBusy(true)
      setError(null)
      try {
        const r = await submitEdit(found.id, check.value)
        onDone({ customer: r.customer, existed: true, source: 'ketoan', localSaved: true, message: r.message })
      } catch (err) {
        const details = (err as { details?: { field?: EditCustomerField } }).details
        setError({ field: details?.field, message: err instanceof Error ? err.message : String(err) })
      } finally {
        setBusy(false)
      }
      return
    }
    const check = validateNewCustomer(values)
    if (!check.ok) return setError({ field: check.field, message: check.message })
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
        <form onSubmit={(e) => void onSubmit(e)} className="grid gap-3" aria-label={found ? 'Khách đã có' : 'Thêm khách'}>
          <DialogHeader>
            <DialogTitle>{found ? 'Khách đã có' : 'Thêm khách'}</DialogTitle>
            <DialogDescription>
              {found
                ? canEdit
                  ? `SĐT ${found.phone} đã có khách. Sửa thông tin nếu cần rồi lưu; SĐT không đổi được.`
                  : `SĐT ${found.phone} đã có khách. Kế toán chưa bật sửa thông tin khách tại máy bán nên chỉ xem được.`
                : 'Khách vào danh mục kế toán ngay, không cần đơn. SĐT đã có khách thì hộp hiện thông tin khách đó.'}
            </DialogDescription>
          </DialogHeader>
          {FIELDS.filter((f) => !f.existingOnly || found).map((f) => (
            <div key={f.key} className="grid gap-1">
              <Label htmlFor={`add-customer-${f.key}`}>
                {f.label}
                {f.required && <span className="text-destructive"> *</span>}
              </Label>
              <Input
                id={`add-customer-${f.key}`}
                autoComplete="off"
                autoFocus={f.key === (values.phone ? 'name' : 'phone') ? true : undefined}
                inputMode={f.inputMode}
                placeholder={f.placeholder}
                aria-invalid={error?.field === f.key || undefined}
                value={values[f.key]}
                disabled={busy}
                readOnly={f.key !== 'phone' && readOnly}
                onChange={(e) => (f.key === 'phone' ? onPhoneChange(e.target.value) : setValues((v) => ({ ...v, [f.key]: e.target.value })))}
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
            {found && canEdit && (
              <Button type="button" variant="outline" onClick={() => pick(found)} disabled={busy}>
                Chọn, không sửa
              </Button>
            )}
            <Button type="submit" disabled={busy}>
              {busy ? 'Đang lưu…' : found ? (canEdit ? 'Lưu và chọn' : 'Chọn khách này') : 'Lưu khách'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
