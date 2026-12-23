// [2026-12-17 Võ Hoàng] Ô ngày dùng chung của máy bán — cùng khuôn ô kỳ của kế toán (OKyGon, apps/web/src/components/khung/LocGon.tsx):
// luôn hiện dd/mm/yyyy (không theo ngôn ngữ trình duyệt như input type=date — máy tiếng Anh ra 12/14/2026), tiếng Việt; gõ thẳng ngày
// (gõ số tự chèn "/"), hoặc bấm mở hộp: kỳ nhanh bên trái (Hôm nay … Năm trước, như kế toán) + lịch tháng bên phải (khoảng: bấm ngày
// đầu rồi ngày cuối). Giá trị trong / ngoài luôn là YYYY-MM-DD như trước, nên các màn không phải đổi (đóng góp)
import { useEffect, useRef, useState, type ReactNode } from 'react'
import { CalendarDays, CalendarRange, ChevronDown, ChevronLeft, ChevronRight } from 'lucide-react'
import { cn } from '@/lib/utils'
import { DATE_PRESETS, dmyOf, isoOf, maskDmy, parseDmy, presetOf } from './dateUtils'

/* ── Phần dùng chung: hộp nổi, ô gõ dd/mm/yyyy, lịch tháng ───────────────────────────────────────────────────────────────── */

/** Hộp nổi gắn dưới khung: bấm ra ngoài / Esc thì đóng. */
function usePopover() {
  const [open, setOpen] = useState(false)
  const box = useRef<HTMLDivElement>(null)
  useEffect(() => {
    if (!open) return
    const out = (e: MouseEvent) => { if (!box.current?.contains(e.target as Node)) setOpen(false) }
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false) }
    document.addEventListener('mousedown', out)
    document.addEventListener('keydown', esc)
    return () => { document.removeEventListener('mousedown', out); document.removeEventListener('keydown', esc) }
  }, [open])
  return { open, setOpen, box }
}

/** Ô gõ dd/mm/yyyy: gõ đủ ngày hợp lệ là nhận ngay; rời ô mà sai thì trả lại ngày cũ (trống + `allowEmpty` = bỏ ngày). */
function DmyInput({ value, onCommit, label, id, disabled, allowEmpty, className }: {
  value: string; onCommit: (iso: string) => void; label: string; id?: string; disabled?: boolean; allowEmpty?: boolean; className?: string
}) {
  const [text, setText] = useState(dmyOf(value))
  const [shown, setShown] = useState(value)
  if (value !== shown) {
    setShown(value)
    setText(dmyOf(value))
  }
  const bad = text !== '' && text.length === 10 && !parseDmy(text)
  return (
    <input
      id={id}
      aria-label={label}
      aria-invalid={bad || undefined}
      inputMode="numeric"
      autoComplete="off"
      placeholder="dd/mm/yyyy"
      disabled={disabled}
      className={cn('w-[6.6rem] bg-transparent text-center tabular-nums outline-none placeholder:text-muted-foreground disabled:opacity-60', bad && 'text-destructive', className)}
      value={text}
      onChange={(e) => {
        const t = maskDmy(e.target.value)
        setText(t)
        const iso = parseDmy(t)
        if (iso && iso !== value) onCommit(iso)
      }}
      onBlur={() => {
        if (text === '' && allowEmpty) { if (value !== '') onCommit(''); return }
        if (!parseDmy(text)) setText(dmyOf(value))
      }}
    />
  )
}

const THU = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN']

/** Lịch một tháng. `range`: bấm lần 1 = từ ngày, lần 2 = đến ngày (ngày trước thì đổi chỗ), rê chuột xem trước. Không thì bấm = chọn ngày. */
function MonthCalendar({ from, to, today, range, min, max, onPick }: {
  from: string; to: string; today: string; range: boolean; min?: string; max?: string; onPick: (from: string, to: string) => void
}) {
  const [first, setFirst] = useState<string | null>(null)
  const [hover, setHover] = useState<string | null>(null)
  const [month, setMonth] = useState(() => new Date(`${(to || from || today).slice(0, 7)}-01T00:00:00`))
  const y = month.getFullYear(), m = month.getMonth()
  const lead = (new Date(y, m, 1).getDay() + 6) % 7 // thứ Hai đầu tuần
  const days = Array.from({ length: 42 }, (_, k) => new Date(y, m, 1 - lead + k))
  const a = first ?? from, b = first ? (hover ?? first) : to
  const [lo, hi] = a && b && a > b ? [b, a] : [a, b]
  const pick = (d: string) => {
    if (!range) return onPick(d, d)
    if (!first) return setFirst(d)
    onPick(d < first ? d : first, d < first ? first : d)
    setFirst(null)
    setHover(null)
  }
  return (
    <div className="w-[17.5rem] p-2" onMouseLeave={() => setHover(null)}>
      <div className="mb-1 flex items-center justify-between">
        <button type="button" className="rounded-md p-1 hover:bg-muted" aria-label="Xem tháng trước" onClick={() => setMonth(new Date(y, m - 1, 1))}><ChevronLeft className="size-4" /></button>
        <b className="text-sm">Tháng {m + 1}/{y}</b>
        <button type="button" className="rounded-md p-1 hover:bg-muted" aria-label="Xem tháng sau" onClick={() => setMonth(new Date(y, m + 1, 1))}><ChevronRight className="size-4" /></button>
      </div>
      <div className="grid grid-cols-7 gap-y-0.5 text-center text-sm">
        {THU.map((t) => <span key={t} className="py-1 text-xs text-muted-foreground">{t}</span>)}
        {days.map((d) => {
          const v = isoOf(d)
          const off = (!!min && v < min) || (!!max && v > max)
          const inside = !!lo && !!hi && v >= lo && v <= hi
          const end = v === lo || v === hi
          return (
            <button key={v} type="button" disabled={off} aria-label={dmyOf(v)} aria-pressed={end || undefined}
              className={cn('h-8 rounded-md tabular-nums hover:bg-muted disabled:pointer-events-none disabled:opacity-30',
                d.getMonth() !== m && 'text-muted-foreground/60', inside && 'rounded-none bg-primary/10', end && 'rounded-md bg-primary text-primary-foreground hover:bg-primary',
                v === today && 'font-bold underline')}
              onClick={() => pick(v)} onMouseEnter={() => first && setHover(v)}>
              {d.getDate()}
            </button>
          )
        })}
      </div>
      {range && <p className="mt-1 text-xs text-muted-foreground">{first ? `Từ ${dmyOf(first)} — bấm ngày kết thúc` : 'Bấm ngày bắt đầu rồi ngày kết thúc'}</p>}
    </div>
  )
}

const FRAME = 'relative inline-flex h-8 items-center gap-1 rounded-lg border border-input bg-background px-1.5 text-sm focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/50'
const DROP = 'absolute left-0 top-full z-50 mt-1 flex rounded-xl border bg-popover text-popover-foreground shadow-lg'
const todayIso = () => isoOf(new Date())

/* ── Khoảng ngày Từ – Đến ───────────────────────────────────────────────────────────────────────────────────────────────── */

/**
 * Khoảng ngày "dd/mm/yyyy – dd/mm/yyyy ▾" (Từ ngày / Đến ngày gõ được). Bấm biểu tượng lịch / mũi tên: kỳ nhanh + lịch chọn khoảng.
 * `today`: ngày làm việc của máy bán (mặc định ngày máy) — gốc của kỳ nhanh. `allowEmpty`: thêm "Mọi ngày" (bỏ trống cả hai ngày).
 */
export function DateRange({ from, to, onChange, today, allowEmpty, max }: {
  from: string; to: string; onChange: (from: string, to: string) => void; today?: string; allowEmpty?: boolean; max?: string
}) {
  const t = today || todayIso()
  const { open, setOpen, box } = usePopover()
  const preset = presetOf(from, to, t)
  const choose = (a: string, b: string) => { onChange(a, b); setOpen(false) }
  const toggle = { open: open, title: preset ? `Kỳ: ${preset.label}` : 'Chọn kỳ', onClick: () => setOpen((o) => !o) }
  return (
    <div ref={box} className={FRAME}>
      <PopoverToggle {...toggle} label="Chọn kỳ"><CalendarRange className="size-4" /></PopoverToggle>
      <DmyInput label="Từ ngày" value={from} allowEmpty={allowEmpty} onCommit={(v) => onChange(v, to)} />
      <span className="text-muted-foreground">–</span>
      <DmyInput label="Đến ngày" value={to} allowEmpty={allowEmpty} onCommit={(v) => onChange(from, v)} />
      <PopoverToggle {...toggle} label="Mở lịch chọn kỳ"><ChevronDown className="size-4" /></PopoverToggle>
      {open && (
        <div className={DROP} role="dialog" aria-label="Chọn kỳ">
          <div className="flex w-44 flex-col border-r p-1.5">
            {DATE_PRESETS.map((x) => (
              <button key={x.key} type="button" className={cn('rounded-md px-2.5 py-1.5 text-left text-sm hover:bg-muted', x === preset && 'bg-primary/10 font-semibold text-primary')}
                onClick={() => choose(...x.range(t))}>{x.label}</button>
            ))}
            {allowEmpty && (
              <button type="button" className={cn('rounded-md px-2.5 py-1.5 text-left text-sm hover:bg-muted', !from && !to && 'bg-primary/10 font-semibold text-primary')}
                onClick={() => choose('', '')}>Mọi ngày</button>
            )}
          </div>
          <MonthCalendar from={from} to={to} today={t} range max={max} onPick={choose} />
        </div>
      )}
    </div>
  )
}

/** Nút mở / đóng hộp kỳ (biểu tượng lịch đầu khung, mũi tên cuối khung). */
function PopoverToggle({ open, title, label, onClick, children }: { open: boolean; title: string; label: string; onClick: () => void; children: ReactNode }) {
  return (
    <button type="button" className="rounded p-0.5 text-muted-foreground hover:text-foreground" aria-label={label} aria-expanded={open} title={title} onClick={onClick}>
      {children}
    </button>
  )
}

/* ── Một ngày ───────────────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Ô một ngày "dd/mm/yyyy 📅" — gõ được; bấm biểu tượng mở lịch tháng (+ nút Hôm nay). Giá trị YYYY-MM-DD. */
export function DateInput({ value, onChange, id, label, min, max, disabled, allowEmpty, className, today }: {
  value: string; onChange: (iso: string) => void; id?: string; label: string; min?: string; max?: string; disabled?: boolean
  allowEmpty?: boolean; className?: string; today?: string
}) {
  const t = today || todayIso()
  const { open, setOpen, box } = usePopover()
  const choose = (v: string) => { onChange(v); setOpen(false) }
  const okToday = (!min || t >= min) && (!max || t <= max)
  return (
    <div ref={box} className={cn(FRAME, disabled && 'bg-muted opacity-70', className)}>
      <DmyInput id={id} label={label} value={value} disabled={disabled} allowEmpty={allowEmpty} onCommit={onChange} className="flex-1 text-left" />
      <button type="button" disabled={disabled} className="rounded p-0.5 text-muted-foreground hover:text-foreground disabled:pointer-events-none"
        aria-label={`Mở lịch ${label}`} aria-expanded={open} onClick={() => setOpen((o) => !o)}>
        <CalendarDays className="size-4" />
      </button>
      {open && (
        <div className={cn(DROP, 'flex-col')} role="dialog" aria-label={`Chọn ${label}`}>
          <MonthCalendar from={value} to={value} today={t} range={false} min={min} max={max} onPick={(a) => choose(a)} />
          <div className="flex justify-end border-t p-1.5">
            <button type="button" disabled={!okToday} className="rounded-md px-2.5 py-1 text-sm hover:bg-muted disabled:opacity-40" onClick={() => choose(t)}>Hôm nay</button>
          </div>
        </div>
      )}
    </div>
  )
}
