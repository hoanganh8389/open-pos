import { useEffect, useRef, useState, type DragEvent } from 'react'
import { BOOT } from '@/app/boot'
import { PosButton, PosIconButton } from '@/shared/ui/pos'
import { legacyHeaderHtml } from './legacyHeaderHtml'
import { REACT_ROUTE_BY_HASH, SALES_TAB, pageTabs, usePageTabs } from './pageTabs'

// Khối đầu trang giống màn POS cũ (15/11/2026): logo, tên shop, menu chức năng, thẻ nhân viên — HTML do vỏ WP dựng bằng CHÍNH
// partial của màn cũ (tgs_pos/includes/class-tgs-pos-react-shell.php::legacy_chrome, <template id="pos-legacy-header">), nên menu
// theo đúng trang / quyền của shop. Ở đây chỉ làm phần JS màn cũ làm: mở / đóng nhóm menu, mở trang con, chốt ca, đổi mật khẩu.
// Chạy ngoài vỏ WP (dev, e2e) thì không có khối này → dùng thanh menu React (AppNav).

export function LegacyHeader() {
  const ref = useRef<HTMLDivElement>(null)
  const html = legacyHeaderHtml()

  useEffect(() => {
    const root = ref.current
    if (!root) return
    const groups = () => [...root.querySelectorAll<HTMLElement>('.pos-compact-menu__group')]
    const closeAll = (except?: Element) => {
      for (const g of groups()) {
        if (g === except) continue
        g.classList.remove('is-open')
        g.querySelector('.pos-compact-menu__group-toggle')?.setAttribute('aria-expanded', 'false')
      }
    }
    const onClick = (e: MouseEvent) => {
      const target = e.target as HTMLElement
      const toggle = target.closest<HTMLElement>('.pos-compact-menu__group-toggle')
      if (toggle) {
        const group = toggle.closest('.pos-compact-menu__group')
        if (!group) return
        const open = !group.classList.contains('is-open')
        closeAll(group)
        group.classList.toggle('is-open', open)
        toggle.setAttribute('aria-expanded', String(open))
        return
      }
      // Trang con: mở thành TAB ngay trên màn bán như màn cũ (H1) — màn đã có bản React mở thẳng component, trang chưa làm lại
      // mở trong khung (iframe). Giỏ hàng nằm sẵn phía sau, không tải lại trang.
      const page = target.closest<HTMLElement>('[data-compact-page-trigger]')
      if (page?.dataset.modalUrl) {
        e.preventDefault()
        closeAll()
        const label = page.dataset.modalTitle || page.textContent?.trim() || 'Trang'
        // [2026-11-25 Võ Hoàng] Mục menu mở modal ở màn cũ (#tgs-qr-config) → màn React tương ứng.
        const hashRoute = REACT_ROUTE_BY_HASH[page.dataset.modalUrl]
        if (hashRoute) {
          pageTabs.open(label, { route: hashRoute })
          return
        }
        if (!pageTabs.open(label, page.dataset.modalUrl)) window.location.href = page.dataset.modalUrl
        return
      }
      // Thẻ nhân viên: "Chốt ca cuối ngày" → tab Chốt ca của máy bán; "Đổi mật khẩu" → hồ sơ WP.
      if (target.closest('.pos-shift-close')) {
        e.preventDefault()
        closeAll()
        pageTabs.open('Chốt ca', { route: 'shift' })
        return
      }
      const btn = target.closest<HTMLElement>('button.pos-compact-menu__btn--child')
      if (btn && /Đổi mật khẩu/.test(btn.textContent ?? '')) {
        e.preventDefault()
        window.location.href = `${BOOT?.wpRest?.replace(/wp-json\/?$/, '') ?? '/'}wp-admin/profile.php`
      }
    }
    const onDocClick = (e: MouseEvent) => {
      if (!root.contains(e.target as Node)) closeAll()
    }
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') closeAll()
    }
    // onclick="window.TGSShiftClose…" của partial cũ không chạy được ở đây (không có script màn cũ): bỏ để khỏi báo lỗi.
    for (const el of root.querySelectorAll('[onclick]')) el.removeAttribute('onclick')
    root.addEventListener('click', onClick)
    document.addEventListener('click', onDocClick)
    document.addEventListener('keydown', onKey)
    return () => {
      root.removeEventListener('click', onClick)
      document.removeEventListener('click', onDocClick)
      document.removeEventListener('keydown', onKey)
    }
  }, [html])

  if (!html) return null
  return <div ref={ref} className="pos-legacy-header" dangerouslySetInnerHTML={{ __html: html }} />
}

/**
 * Thanh tab dưới menu như màn cũ: "Bán hàng" (gốc, luôn có) + tab ghim "Quản lý giao dịch thanh toán" + trang đã mở. Bấm để
 * chuyển, × để đóng, kéo thả đổi chỗ (tab ghim đứng yên), nút "Đóng tất cả" giữ lại Bán hàng và tab ghim.
 */
export function LegacyPageTabs() {
  const { tabs, active } = usePageTabs()
  const [drag, setDrag] = useState<string | null>(null)
  const payments = BOOT?.legacyUrls?.payments
  useEffect(() => {
    if (payments) pageTabs.pin('Quản lý giao dịch thanh toán', payments)
  }, [payments])
  const closable = tabs.some((t) => !t.pinned)
  const dropProps = (id: string) => ({
    onDragOver: (e: DragEvent) => { if (drag) e.preventDefault() },
    onDrop: (e: DragEvent) => { e.preventDefault(); if (drag) pageTabs.move(drag, id); setDrag(null) },
  })
  return (
    <div id="pos-page-tabs" className="pos-page-tabs">
      <div id="pos-page-tabs-strip" className="pos-page-tabs__strip">
        <div role="tab" tabIndex={0} aria-selected={active === SALES_TAB} title="Bán hàng (tab cố định)"
          className={`pos-page-tab pos-page-tab--pinned${active === SALES_TAB ? ' is-active' : ''}`}
          onClick={() => pageTabs.activate(SALES_TAB)} onKeyDown={(e) => { if (e.key === 'Enter') pageTabs.activate(SALES_TAB) }} {...dropProps(SALES_TAB)}>
          <span className="pos-page-tab__label">Bán hàng</span>
        </div>
        {tabs.map((t) => (
          <div key={t.id} role="tab" tabIndex={0} aria-selected={active === t.id} data-tab-id={t.id}
            className={`pos-page-tab${active === t.id ? ' is-active' : ''}${t.pinned ? ' pos-page-tab--pinned' : ''}`}
            title={t.pinned ? `${t.label} (tab cố định)` : `${t.label} — kéo để đổi chỗ`}
            draggable={!t.pinned} onDragStart={() => setDrag(t.id)} onDragEnd={() => setDrag(null)} {...dropProps(t.id)}
            onClick={() => pageTabs.activate(t.id)} onKeyDown={(e) => { if (e.key === 'Enter') pageTabs.activate(t.id) }}>
            <span className="pos-page-tab__label">{t.label}</span>
            {!t.pinned && (
              <PosIconButton variant="page-tab-close" title={`Đóng ${t.label}`}
                onClick={(e) => { e.stopPropagation(); pageTabs.close(t.id) }}>×</PosIconButton>
            )}
          </div>
        ))}
      </div>
      {closable && (
        <PosButton variant="page-tabs-action" id="pos-page-tabs-close-all"
          title="Đóng mọi trang, giữ lại Bán hàng và Quản lý giao dịch thanh toán" onClick={() => pageTabs.closeAll()}>
          Đóng tất cả
        </PosButton>
      )}
    </div>
  )
}
