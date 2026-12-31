import { useEffect, useRef, useState, type MouseEvent } from 'react'
import { PosButton } from '@/shared/ui/pos'
import { openShiftDialog } from '@/features/shift/shiftDialogStore'
import { ChangePasswordDialog } from './ChangePasswordDialog'
import { MenuIcon } from './MenuIcon'
import { openMenuItem } from './openPage'
import { useKeepInViewport } from './keepInViewport'
import type { HeaderMenuGroup, HeaderMenuItem, PosHeaderData } from '@/infrastructure/posHeader'

// [2026-11-25 Võ Hoàng] Khối đầu trang màn bán dựng bằng React (thay HTML partial màn cũ chèn nguyên khối): logo, tên shop, thanh
// menu chức năng, thẻ nhân viên. Dữ liệu từ vỏ WP (BOOT.header — cùng hàm dựng menu của POS cũ); DOM + lớp CSS y màn cũ
// (pos-compact-menu.php, pos-compact-account.php) nên trông giống hệt. Bấm nút nhóm để mở / đóng (mở nhóm này thì nhóm kia đóng),
// bấm ra ngoài hoặc Esc thì đóng. Mục menu → tab trang trên màn bán (màn React nếu có, không thì trang cũ trong khung).

/** Gắn biến CSS lên phần tử (thứ tự hiện mục, số cột mega-menu) — CSS màn cũ đọc các biến này. */
const cssVar = (name: string, value: number) => (el: HTMLElement | null) => {
  el?.style.setProperty(name, String(value))
}

function MenuItem({ item, onDone }: { item: HeaderMenuItem; onDone: () => void }) {
  const cls = item.highlight ? 'is-highlight' : undefined
  // 'navigate': điều hướng thật (đổi cấu hình rồi về màn bán) — mở thành tab sẽ thành màn bán lồng trong màn bán.
  if (item.navigate) {
    return (
      <a href={item.url} ref={cssVar('--pos-menu-item-index', item.index)} className={`pos-compact-menu__btn pos-compact-menu__btn--child${cls ? ` ${cls}` : ''}`}>
        <MenuIcon name={item.icon} />
        <span>{item.label}</span>
      </a>
    )
  }
  return (
    <PosButton
      variant="menu-child"
      className={cls}
      ref={cssVar('--pos-menu-item-index', item.index)}
      data-compact-page-trigger="1"
      data-modal-title={item.label}
      data-modal-url={item.url}
      onClick={() => {
        onDone()
        openMenuItem(item.label, item.url)
      }}
    >
      <MenuIcon name={item.icon} />
      <span>{item.label}</span>
    </PosButton>
  )
}

type GroupProps = { open: boolean; onToggle: () => void; onDone: () => void }

function MenuGroup({ group, open, onToggle, onDone }: GroupProps & { group: HeaderMenuGroup }) {
  const panelId = `pos-menu-${group.key}`
  const panelRef = useKeepInViewport(open)
  const megaSections = group.sections.filter((s) => s.items.length > 0)
  const sections = group.sections.map((s, i) => (
    <MenuSection key={`${s.title}-${i}`} title={s.title} items={s.items} onDone={onDone} />
  ))
  return (
    <div className={`pos-compact-menu__group${open ? ' is-open' : ''}`} data-compact-menu-group={group.key}>
      <PosButton variant="menu-toggle" className={group.highlight ? 'has-highlight' : undefined} aria-expanded={open} aria-controls={panelId} onClick={onToggle}>
        <MenuIcon name={group.icon} />
        <span>{group.label}</span>
      </PosButton>
      {group.mega ? (
        <div id={panelId} className="pos-compact-menu__group-items pos-compact-menu__group-items--mega"
          ref={(el) => {
            panelRef.current = el
            // [2026-12-30 Võ Hoàng] Số cột theo tiểu mục thật đang hiện (cột bị ẩn hết mục thì bỏ) — không thì panel thừa khoảng trắng bên phải (đóng góp)
            cssVar('--mega-cols', megaSections.length || group.cols)(el)
          }}>
          {megaSections.map((s, i) => (
            <div key={`${s.title}-${i}`} className="pos-compact-menu__col">
              <MenuSection title={s.title} items={s.items} onDone={onDone} />
            </div>
          ))}
        </div>
      ) : (
        <div id={panelId} className="pos-compact-menu__group-items" ref={panelRef}>{sections}</div>
      )}
    </div>
  )
}

function MenuSection({ title, items, onDone }: { title: string; items: HeaderMenuItem[]; onDone: () => void }) {
  return (
    <>
      {title && <div className="pos-compact-menu__subhead">{title}</div>}
      {items.map((it) => <MenuItem key={`${it.key}-${it.index}`} item={it} onDone={onDone} />)}
    </>
  )
}

/** Thẻ nhân viên: nút Mở ca / Chốt ca luôn hiện ngay dưới thẻ; menu thả: Đổi mật khẩu (hộp thoại trên POS), Đăng xuất. */
// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: đổi "Chốt ca cuối ngày" → "Chốt ca" (chốt theo ca, không theo ngày);
// nút đưa ra ngoài thẻ nhân viên (trước phải rê chuột mới thấy), chữ theo trạng thái ca, bấm mở hộp thoại thay tab. (đóng góp)
function AccountGroup({ data, open, onToggle, onDone, shiftOpen }: GroupProps & { data: PosHeaderData; shiftOpen: boolean | undefined }) {
  const panelRef = useKeepInViewport(open)
  const [passwordOpen, setPasswordOpen] = useState(false) // chốt 23/12 mục 7
  const opening = shiftOpen === false
  return (
    <div className={`pos-compact-menu__group pos-compact-menu__group--account has-shift-btn${open ? ' is-open' : ''}`} data-compact-menu-group="account">
      <PosButton variant="menu-toggle" className="pos-compact-account" aria-expanded={open} aria-haspopup="true" aria-controls="pos-menu-account"
        title="Tài khoản: đổi mật khẩu, đăng xuất" onClick={onToggle}>
        <span className="pos-compact-account__avatar" aria-hidden="true">
          <MenuIcon name="user" bare />
        </span>
        <span className="pos-compact-account__text">
          <span className="pos-compact-account__eyebrow">Nhân viên phụ trách</span>
          <span className="pos-compact-account__name">{data.cashierName}</span>
        </span>
      </PosButton>
      <PosButton variant="menu" className="pos-shift-close"
        title={opening ? 'Mở ca: đếm tiền đầu ca trong két rồi mở ca để bán' : 'Chốt ca: đếm két theo mệnh giá, xem việc còn dở, in phiếu chốt ca, xuất Excel tồn kho'}
        onClick={() => {
          onDone()
          openShiftDialog()
        }}>
        <MenuIcon name="shift-close" />
        <span className="pos-shift-close__label">{opening ? 'Mở ca' : 'Chốt ca'}</span>
      </PosButton>
      <div id="pos-menu-account" className="pos-compact-menu__group-items" ref={panelRef}>
        {/* [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 7: mở hộp thoại đổi mật khẩu ngay trên POS, không sang hồ sơ WP (đóng góp) */}
        <PosButton variant="menu-child" title="Đổi mật khẩu đăng nhập (dùng chung mọi cửa hàng)"
          onClick={() => {
            onDone()
            setPasswordOpen(true)
          }}>
          <MenuIcon name="lock" />
          <span>Đổi mật khẩu</span>
        </PosButton>
        <ChangePasswordDialog open={passwordOpen} onOpenChange={setPasswordOpen} />
        <a href={data.logoutUrl} className="pos-compact-menu__btn pos-compact-menu__btn--child pos-compact-account__logout">
          <MenuIcon name="logout" />
          <span>Đăng xuất</span>
        </a>
      </div>
    </div>
  )
}

const ACCOUNT = 'account'

/** `shiftOpen`: chi nhánh đang có ca mở (bootstrap); undefined = đang tải. */
export function PosHeader({ data, shiftOpen }: { data: PosHeaderData; shiftOpen?: boolean | undefined }) {
  const menuRef = useRef<HTMLDivElement>(null)
  const [open, setOpen] = useState<string | null>(null)

  useEffect(() => {
    if (open === null) return
    const onDocClick = (e: globalThis.MouseEvent) => {
      if (!menuRef.current?.contains(e.target as Node)) setOpen(null)
    }
    const onKey = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      // Đóng và trả tiêu điểm về nút nhóm vừa mở (bàn phím đi tiếp được).
      const toggle = menuRef.current?.querySelector<HTMLElement>(`[data-compact-menu-group="${open}"] > .pos-compact-menu__group-toggle`)
      setOpen(null)
      toggle?.focus()
    }
    document.addEventListener('click', onDocClick)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('click', onDocClick)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  const close = () => setOpen(null)
  const toggle = (key: string) => setOpen((cur) => (cur === key ? null : key))
  const onPromoted = (item: HeaderMenuItem) => (e: MouseEvent) => {
    e.preventDefault()
    close()
    openMenuItem(item.label, item.url)
  }

  return (
    <div className="pos-legacy-header">
      <div className="pos-compact-top-row">
        <div className="pos-compact-brand">
          <img src={data.logoUrl} alt="Logo" className="pos-compact-brand__logo" />
          <h1 className="pos-compact-brand__title">{data.storeName}</h1>
        </div>
        <div className="pos-compact-menu" ref={menuRef}>
          {data.groups.map((g) => (
            <MenuGroup key={g.key} group={g} open={open === g.key} onToggle={() => toggle(g.key)} onDone={close} />
          ))}
          {data.promoted.map((p) => (
            <PosButton key={p.key} variant="menu-promoted" className={`pos-compact-menu__btn--promoted-${p.key}`}
              data-compact-page-trigger="1" data-modal-title={p.label} data-modal-url={p.url} onClick={onPromoted(p)}>
              <MenuIcon name={p.icon} />
              <span>{p.label}</span>
            </PosButton>
          ))}
          <AccountGroup data={data} open={open === ACCOUNT} onToggle={() => toggle(ACCOUNT)} onDone={close} shiftOpen={shiftOpen} />
        </div>
      </div>
    </div>
  )
}
