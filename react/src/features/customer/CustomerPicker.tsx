import { useDeferredValue, useState, type KeyboardEvent, type Ref } from 'react'
import { Pencil, UserRound, X } from 'lucide-react'
import { isFullPhone, normalizePhone } from '@tgs/pos-core'
import { useCustomerSearch } from '@/api/hooks'
import type { Customer } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { isLocked } from '@/features/cart/cartLogic'
import { useActiveTab, useCart } from '@/features/cart/store'
import { cn } from '@/lib/utils'

// Chọn khách cho hoá đơn đang mở (docs 02 §khách, 06 §2.4): gõ SĐT / tên → gợi ý → Enter chọn.
// Gõ đủ 10 số mà chưa có khách → nhập tên → khách mới, tạo khi chốt đơn. Bỏ chọn = khách lẻ.
// NT-BH-034: hồ sơ khách lúc bán có MST, email, địa chỉ, tên công ty — sửa tại chỗ (như pos-customer.js cũ), đi theo đơn để màn
// "Khách xuất hoá đơn" điền sẵn.

const INFO_LABEL = { taxCode: 'Mã số thuế / CCCD', companyName: 'Tên công ty', email: 'Email nhận hoá đơn', address: 'Địa chỉ' } as const

export function CustomerPicker({ ref }: { ref?: Ref<HTMLInputElement> }) {
  const tab = useActiveTab()
  const setCustomer = useCart((s) => s.setCustomer)
  const locked = isLocked(tab)
  const [q, setQ] = useState('')
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(0)
  const [newName, setNewName] = useState('')
  const [editing, setEditing] = useState(false)
  const deferredQ = useDeferredValue(q)
  const search = useCustomerSearch(deferredQ)
  const results = search.data ?? []
  const phone = normalizePhone(q)
  const askNew = isFullPhone(phone) && !search.isFetching && search.data !== undefined && !results.some((c) => c.phone === phone)

  function choose(c: Customer) {
    setCustomer({
      id: c.id, name: c.name, phone: c.phone,
      ...(c.taxCode ? { taxCode: c.taxCode } : {}), ...(c.email ? { email: c.email } : {}), ...(c.address ? { address: c.address } : {}),
      birthday: c.birthday ?? null, memberLevel: c.memberLevel ?? null,
    })
    reset()
  }
  function reset() {
    setQ('')
    setNewName('')
    setOpen(false)
    setActive(0)
  }

  function onKeyDown(e: KeyboardEvent<HTMLInputElement>) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault()
      setOpen(true)
      const step = e.key === 'ArrowDown' ? 1 : -1
      setActive((i) => (results.length ? (i + step + results.length) % results.length : 0))
    } else if (e.key === 'Enter') {
      e.preventDefault()
      const exact = results.find((c) => c.phone === phone)
      const picked = exact ?? (open ? results[active] : undefined)
      if (picked) choose(picked)
    } else if (e.key === 'Escape') setOpen(false)
  }

  if (tab.customer) {
    const c = tab.customer
    return (
      <div className="space-y-2 rounded-md border p-2">
      <div className="flex items-start gap-2">
        <UserRound className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
        <div className="min-w-0 flex-1 text-sm">
          <p className="truncate font-medium">{c.name}</p>
          <p className="text-muted-foreground">
            {c.phone}
            {c.taxCode ? ` · MST ${c.taxCode}` : ''}
            {!c.id && ' · khách mới'}
          </p>
          {(c.companyName || c.email || c.address) && (
            <p className="truncate text-xs text-muted-foreground">{[c.companyName, c.email, c.address].filter(Boolean).join(' · ')}</p>
          )}
        </div>
        <Button size="icon-xs" variant="ghost" aria-label="Sửa thông tin hoá đơn của khách" aria-expanded={editing} disabled={locked} onClick={() => setEditing((v) => !v)}>
          <Pencil />
        </Button>
        <Button size="icon-xs" variant="ghost" aria-label="Bỏ chọn khách (về khách lẻ)" disabled={locked} onClick={() => setCustomer(undefined)}>
          <X />
        </Button>
      </div>
      {editing && !locked && (
        <div className="grid gap-1.5 text-sm" aria-label="Thông tin hoá đơn của khách">
          {(['taxCode', 'companyName', 'email', 'address'] as const).map((k) => (
            <Input
              key={k}
              aria-label={INFO_LABEL[k]}
              placeholder={INFO_LABEL[k]}
              value={c[k] ?? ''}
              inputMode={k === 'taxCode' ? 'numeric' : k === 'email' ? 'email' : undefined}
              onChange={(e) => setCustomer({ ...c, [k]: e.target.value })}
            />
          ))}
        </div>
      )}
      </div>
    )
  }

  return (
    <div className="relative space-y-2">
      <Input
        ref={ref}
        role="combobox"
        aria-label="Tìm khách"
        aria-expanded={open && results.length > 0}
        aria-controls="customer-search-list"
        placeholder="Khách lẻ — gõ SĐT hoặc tên (F4)"
        disabled={locked}
        value={q}
        onChange={(e) => {
          setQ(e.target.value)
          setOpen(true)
          setActive(0)
        }}
        onKeyDown={onKeyDown}
        onFocus={() => q && setOpen(true)}
        onBlur={() => setOpen(false)}
      />
      {open && results.length > 0 && (
        <div id="customer-search-list" role="listbox" className="absolute z-50 mt-1 max-h-72 w-full overflow-auto rounded-md border bg-popover text-sm shadow-md">
          {results.map((c, i) => (
            <div
              key={c.id}
              role="option"
              aria-selected={i === active}
              onMouseDown={(e) => {
                e.preventDefault()
                choose(c)
              }}
              onMouseEnter={() => setActive(i)}
              className={cn('cursor-pointer px-3 py-1.5', i === active && 'bg-accent')}
            >
              <p className="font-medium">{c.name}</p>
              <p className="text-muted-foreground">
                {c.phone} · {c.orderCount} đơn
              </p>
            </div>
          ))}
        </div>
      )}
      {askNew && (
        <form
          className="space-y-2 rounded-md border border-dashed p-2"
          onSubmit={(e) => {
            e.preventDefault()
            if (newName.trim()) {
              setCustomer({ name: newName.trim(), phone })
              reset()
            }
          }}
        >
          <Label htmlFor="new-customer-name" className="text-muted-foreground">
            SĐT {phone} chưa có khách — khách mới:
          </Label>
          <Input id="new-customer-name" placeholder="Tên khách" value={newName} onChange={(e) => setNewName(e.target.value)} />
          <Button type="submit" size="sm" className="w-full" disabled={!newName.trim()}>
            Dùng khách mới
          </Button>
        </form>
      )}
      {search.error && <p className="text-sm text-destructive">{search.error.message}</p>}
    </div>
  )
}
