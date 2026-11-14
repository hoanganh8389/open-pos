import { useEffect, useRef } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { BOOT } from '@/app/boot'
import { legacyHeaderHtml } from './legacyHeaderHtml'

// Khối đầu trang giống màn POS cũ (15/11/2026): logo, tên shop, menu chức năng, thẻ nhân viên — HTML do vỏ WP dựng bằng CHÍNH
// partial của màn cũ (tgs_pos/includes/class-tgs-pos-react-shell.php::legacy_chrome, <template id="pos-legacy-header">), nên menu
// theo đúng trang / quyền của shop. Ở đây chỉ làm phần JS màn cũ làm: mở / đóng nhóm menu, mở trang con, chốt ca, đổi mật khẩu.
// Chạy ngoài vỏ WP (dev, e2e) thì không có khối này → dùng thanh menu React (AppNav).

export function LegacyHeader() {
  const ref = useRef<HTMLDivElement>(null)
  const navigate = useNavigate()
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
      // Trang con (màn cũ mở trong khung): mở thẳng trang đó. Trang đã có màn React thì vỏ WP tự chuyển sang /pos/<màn>.
      const page = target.closest<HTMLElement>('[data-compact-page-trigger]')
      if (page?.dataset.modalUrl) {
        e.preventDefault()
        window.location.href = page.dataset.modalUrl
        return
      }
      // Thẻ nhân viên: "Chốt ca cuối ngày" → màn Chốt ca của máy bán; "Đổi mật khẩu" → hồ sơ WP.
      if (target.closest('.pos-shift-close')) {
        e.preventDefault()
        closeAll()
        void navigate('/shift')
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
  }, [navigate, html])

  if (!html) return null
  return <div ref={ref} className="pos-legacy-header" dangerouslySetInnerHTML={{ __html: html }} />
}

/** Thanh tab dưới menu như màn cũ: "Bán hàng" (máy bán) + "Quản lý giao dịch thanh toán" (trang cũ của WP). */
export function LegacyPageTabs() {
  const location = useLocation()
  const navigate = useNavigate()
  const payments = BOOT?.legacyUrls?.payments
  return (
    <div id="pos-page-tabs" className="pos-page-tabs">
      <div id="pos-page-tabs-strip" className="pos-page-tabs__strip">
        <button type="button" className={`pos-page-tab${location.pathname === '/' ? ' is-active' : ''}`} onClick={() => void navigate('/')}>
          <span className="pos-page-tab__label">Bán hàng</span>
        </button>
        {payments && (
          <a className="pos-page-tab" href={payments}>
            <span className="pos-page-tab__label">Quản lý giao dịch thanh toán</span>
          </a>
        )}
      </div>
    </div>
  )
}
