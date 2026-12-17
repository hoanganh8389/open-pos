import { useDeferredValue, useState, type KeyboardEvent, type Ref } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { isFullPhone, normalizePhone } from '@tgs/pos-core'
import { useCustomerSearch, useFeatures } from '@/api/hooks'
import { checkNewCustomer } from '@/api/hooks/backoffice'
import type { Customer } from '@/api/types'
import { toCartCustomer, type AddCustomerResult } from '@/api/customerGateway'
import { AddCustomerDialog } from '@/features/customer/AddCustomerDialog'
import { isLocked } from '@/features/cart/cartLogic'
import { useActiveTab, useCart } from '@/features/cart/store'
import { PosButton, PosField, PosIconButton, PosInput, PosLabel } from '@/shared/ui/pos'
import { useFallback } from '@/features/fallback/store'
import { useOpenPage } from '../header/openPage'

// Ô "Khách hàng" giống màn POS cũ (.pos-compact-customer-search + .pos-compact-customer-dropdown): gõ SĐT / tên → danh sách;
// đầu danh sách: "Khách lẻ", "+ Tạo khách" (khi không thấy). Khách mới: gõ đủ 10 số chưa có khách → nhập
// tên → khách mới, tạo khi chốt đơn. Quả địa cầu: tra khách toàn quốc. Đã chọn khách: ô hiện tên · SĐT, nút × bỏ chọn.

export function LegacyCustomerSearch({ ref }: { ref?: Ref<HTMLInputElement> }) {
  const tab = useActiveTab()
  const setCustomer = useCart((s) => s.setCustomer)
  const openPage = useOpenPage()
  const locked = isLocked(tab)
  const [q, setQ] = useState('')
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(0)
  const [creating, setCreating] = useState(false)
  const [newName, setNewName] = useState('')
  // NT-BH-029: kiểm ở máy chủ trước khi dùng khách mới — trùng SĐT thì báo và mở khách cũ.
  const [checking, setChecking] = useState(false)
  const [notice, setNotice] = useState('')
  // [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — nút "Thêm khách": tạo khách ngay (website → kế toán), không cần đơn (đóng góp)
  const [adding, setAdding] = useState(false)
  const queryClient = useQueryClient()
  const { customerEdit } = useFeatures()
  const deferredQ = useDeferredValue(q)
  const search = useCustomerSearch(deferredQ)
  const results = search.data ?? []
  const phone = normalizePhone(q)
  const notFound = !search.isFetching && search.data !== undefined && results.length === 0
  // [2026-12-01 02:00 PM Võ Hoàng] NT-BH-077 (L7, chốt câu 3): không tra được khách (mất mạng / dự phòng) → ghi khách theo SĐT kèm đơn;
  // gửi bù máy chủ khớp khách theo SĐT và tích điểm. Lúc mất mạng không đổi điểm / voucher (useCheckout chặn).
  const fallback = useFallback((s) => s.active)
  const [offlineName, setOfflineName] = useState('')
  const offline = !tab.customer && (fallback || !!search.error) && isFullPhone(phone)

  function choose(c: Customer) {
    setCustomer({ id: c.id, name: c.name, phone: c.phone, ...(c.taxCode ? { taxCode: c.taxCode } : {}), birthday: c.birthday ?? null, memberLevel: c.memberLevel ?? null })
    reset()
  }
  function reset() {
    setQ('')
    setNewName('')
    setCreating(false)
    setOpen(false)
    setActive(0)
  }
  function onAdded(r: AddCustomerResult) {
    setCustomer(toCartCustomer(r.customer))
    reset()
    setAdding(false)
    setNotice(r.existed ? `Khách đã có — ${r.message}` : r.message)
    // Khách vừa vào danh mục kế toán: ô tìm khách hỏi lại máy chủ, không dùng kết quả cũ trong bộ nhớ đệm.
    void queryClient.invalidateQueries({ queryKey: ['customers'] })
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
      else if (isFullPhone(phone) && notFound) setCreating(true)
    } else if (e.key === 'Escape') setOpen(false)
  }

  const c = tab.customer
  // [2026-12-17 Võ Hoàng] hoá đơn từ đơn online: ô khách chỉ hiện SĐT (tên bot ghi có thể kèm chữ thừa; tên vẫn gửi kèm đơn) (đóng góp)
  const shown = c ? (tab.onlineOrderId && c.phone ? c.phone : `${c.name || 'Khách'}${c.phone ? ` · ${c.phone}` : ''}${!c.id ? (c.name ? ' (khách mới)' : ' (ghi theo SĐT)') : ''}`) : q
  return (
    <PosField className="customer-search-container">
      <div className="pos-compact-customer-label-row">
        <PosLabel htmlFor="pos-legacy-customer">Khách hàng</PosLabel>
        {!c && !locked && (
          <PosButton variant="label-link" title="Thêm khách mới ngay, không cần đơn bán" onClick={() => (setNotice(''), setAdding(true))}>
            + Thêm khách
          </PosButton>
        )}
      </div>
      <div className="pos-compact-customer-search">
        <span className="pos-compact-customer-search__icon">
          <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
          </svg>
        </span>
        <PosInput
          variant="customer-search"
          id="pos-legacy-customer"
          ref={ref}
          type="text"
          // [2026-12-09 Võ Hoàng] Tắt gợi ý tự nhớ của trình duyệt (khung "tên · SĐT" cũ xổ ra khi bấm ô) — chốt 09/12 mục 1 (đóng góp)
          autoComplete="off"
          role="combobox"
          aria-label="Tìm khách"
          aria-expanded={open && q.trim().length >= 2}
          aria-controls="pos-legacy-customer-list"
          placeholder="Gõ tên hoặc SĐT khách hàng... (F4)"
          disabled={locked}
          readOnly={!!c}
          value={shown}
          onChange={(e) => {
            setQ(e.target.value)
            setOpen(true)
            setActive(0)
            setCreating(false)
          }}
          onKeyDown={onKeyDown}
          onFocus={() => q.length >= 2 && setOpen(true)}
          onBlur={() => !creating && setOpen(false)}
        />
        {search.isFetching && q.length >= 2 && (
          <div className="pos-compact-customer-search__loading">
            <div className="spinner" />
          </div>
        )}
        <PosIconButton variant="search-globe" title="Tra lịch sử mua toàn quốc" onClick={() => openPage('Tra cứu lịch sử toàn quốc', 'customer-lookup')}>
          <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth={2}>
            <circle cx="12" cy="12" r="9" />
            <path strokeLinecap="round" d="M3 12h18M12 3a15 15 0 010 18a15 15 0 010-18" />
          </svg>
        </PosIconButton>
        {(q.length > 0 || c) && !locked && (
          <PosIconButton
            variant="search-clear"
            title={c ? 'Bỏ chọn khách (về khách lẻ)' : 'Xóa tìm kiếm'}
            aria-label={c ? 'Bỏ chọn khách (về khách lẻ)' : 'Xóa tìm kiếm'}
            onClick={() => (c ? setCustomer(undefined) : reset())}
          >
            <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
            </svg>
          </PosIconButton>
        )}
        {!c && open && q.trim().length >= 2 && (
          <div id="pos-legacy-customer-list" role="listbox" className="pos-compact-customer-dropdown" onMouseDown={(e) => e.preventDefault()}>
            <div className="pos-compact-customer-dropdown__sticky">
              <div className="pos-compact-customer-dropdown__actions">
                <PosButton variant="dropdown-action" onClick={() => (setCustomer(undefined), reset())}>
                  Khách lẻ
                </PosButton>
                {notFound && (
                  <PosButton
                    variant="dropdown-action-primary"
                    disabled={!isFullPhone(phone)}
                    title={isFullPhone(phone) ? `Tạo khách mới SĐT ${phone}` : 'Gõ đủ số điện thoại (10 số) để tạo khách'}
                    onClick={() => setCreating(true)}
                  >
                    + Tạo khách
                  </PosButton>
                )}
              </div>
            </div>
            {results.map((x, i) => (
              <div
                key={x.id}
                role="option"
                aria-selected={i === active}
                className={`pos-compact-customer-dropdown__item${i === active ? ' is-keyboard-active' : ''}`}
                onMouseEnter={() => setActive(i)}
                onClick={() => choose(x)}
              >
                <div className="flex items-center justify-between gap-2">
                  <span className="pos-compact-customer-dropdown__name">{x.name || 'Khách hàng'}</span>
                  {x.orderCount > 0 && <span className="pos-compact-customer-dropdown__count">{x.orderCount} đơn</span>}
                </div>
                <div className="pos-compact-customer-dropdown__meta">
                  <span>{x.phone}</span>
                </div>
              </div>
            ))}
            {notFound && !creating && <div className="pos-compact-customer-dropdown__empty">Không tìm thấy khách phù hợp.</div>}
            {creating && (
              <form
                className="pos-compact-customer-dropdown__create"
                onSubmit={(e) => {
                  e.preventDefault()
                  const name = newName.trim()
                  if (!name || checking) return
                  setChecking(true)
                  setNotice('')
                  void checkNewCustomer(phone, name)
                    .then((r) => {
                      if (r.status === 'exists') {
                        choose(r.customer)
                        setNotice(r.message)
                      } else {
                        setCustomer({ name: r.customer.name, phone: r.customer.phone })
                        reset()
                      }
                    })
                    .catch((err: unknown) => setNotice(err instanceof Error ? err.message : String(err)))
                    .finally(() => setChecking(false))
                }}
              >
                <PosLabel htmlFor="pos-legacy-new-customer">SĐT {phone} chưa có khách — tên khách mới</PosLabel>
                <PosInput id="pos-legacy-new-customer" autoFocus placeholder="Tên khách" value={newName} onChange={(e) => setNewName(e.target.value)} />
                <PosButton type="submit" variant="dropdown-action-primary" disabled={!newName.trim() || checking}>
                  Dùng khách mới
                </PosButton>
              </form>
            )}
          </div>
        )}
      </div>
      {search.error && <p className="pos-cart-tax-missing">{search.error.message}</p>}
      {offline && !locked && (
        <form
          className="pos-compact-customer-dropdown__create"
          aria-label="Ghi khách theo SĐT khi mất mạng"
          onSubmit={(e) => {
            e.preventDefault()
            setCustomer({ name: offlineName.trim(), phone })
            setOfflineName('')
            reset()
            setNotice(`Mất mạng: đơn ghi SĐT ${phone} — kế toán khớp khách và tích điểm khi gửi bù. Không đổi điểm / voucher lúc này.`)
          }}
        >
          <PosLabel htmlFor="pos-offline-customer-name">Mất mạng: ghi khách theo SĐT {phone}</PosLabel>
          <PosInput id="pos-offline-customer-name" placeholder="Tên khách (không bắt buộc)" value={offlineName} onChange={(e) => setOfflineName(e.target.value)} />
          <PosButton type="submit" variant="dropdown-action-primary">
            Ghi khách theo SĐT
          </PosButton>
        </form>
      )}
      {notice && <p className="pos-cart-tax-missing" role="status">{notice}</p>}
      {adding && (
        <AddCustomerDialog
          open
          initial={q}
          existing={isFullPhone(phone) ? (results.find((x) => normalizePhone(x.phone) === phone) ?? null) : null}
          canEdit={customerEdit}
          onClose={() => setAdding(false)}
          onDone={onAdded}
        />
      )}
    </PosField>
  )
}
