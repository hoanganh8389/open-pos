import { useState, type FormEvent } from 'react'
import { isFullPhone, normalizePhone } from '@tgs/pos-core'
import { lookupCustomer } from '@/api/hooks/backoffice'
import type { Customer } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Empty, PageShell } from '@/shared/ui/page'
import { CustomerOrders } from './CustomerOrders'

// Tra cứu khách theo SĐT (POS cũ pos-customer-lookup.php "Tra cứu lịch sử toàn quốc"). Bản fake chỉ có một chi nhánh;
// bản thật: khách giữ ở kế toán / module pos (Q17), đơn các chi nhánh khác lấy qua `/pos/customers/:id/orders?branch=`.

export default function CustomerLookupPage() {
  const [phone, setPhone] = useState('')
  const [state, setState] = useState<{ phone: string; customer: Customer | null } | null>(null)
  const [busy, setBusy] = useState(false)

  async function search(e: FormEvent) {
    e.preventDefault()
    const p = normalizePhone(phone)
    if (!isFullPhone(p)) return setState({ phone: p, customer: null })
    setBusy(true)
    try {
      setState({ phone: p, customer: await lookupCustomer(p) })
    } finally {
      setBusy(false)
    }
  }

  return (
    <PageShell title="Tra cứu khách">
      <form className="flex gap-2" onSubmit={(e) => void search(e)}>
        <Input aria-label="SĐT khách" className="w-64" inputMode="tel" placeholder="Nhập đủ 10 số" value={phone} onChange={(e) => setPhone(e.target.value)} />
        <Button type="submit" disabled={busy}>
          Tra cứu
        </Button>
      </form>
      {state &&
        (state.customer ? (
          <CustomerOrders customer={state.customer} />
        ) : (
          <Empty>{isFullPhone(state.phone) ? `Không có khách nào dùng SĐT ${state.phone}.` : 'SĐT phải có 10 số, bắt đầu bằng 0.'}</Empty>
        ))}
    </PageShell>
  )
}
