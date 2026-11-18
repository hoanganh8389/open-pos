import { useState } from 'react'
import { Plus, Trash2, X } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'
import { isLocked, MAX_TABS, type InvoiceTab } from './cartLogic'
import { useCart } from './store'

// Thanh tab hoá đơn: chuyển tab, mở tab mới (tối đa 10), đóng tab, xoá giỏ của tab đang mở.
// Đóng / xoá tab còn hàng thì hỏi lại.

type Pending = { kind: 'close' | 'clear'; tab: InvoiceTab } | null

export function InvoiceTabs() {
  const { tabs, activeId, switchTab, newTab, closeTab, resetTab } = useCart()
  const [pending, setPending] = useState<Pending>(null)
  const active = tabs.find((t) => t.id === activeId)

  function askOrRun(kind: 'close' | 'clear', tab: InvoiceTab) {
    if (tab.lines.length === 0) return kind === 'close' ? closeTab(tab.id) : undefined
    setPending({ kind, tab })
  }

  return (
    <div className="flex items-center gap-1 border-b p-2" role="tablist" aria-label="Hoá đơn">
      {tabs.map((t) => (
        <div
          key={t.id}
          className={cn(
            'flex items-center rounded-md border',
            t.id === activeId ? 'border-primary bg-primary text-primary-foreground' : 'bg-background',
          )}
        >
          <button
            role="tab"
            aria-selected={t.id === activeId}
            className="px-3 py-1 text-sm font-medium"
            onClick={() => switchTab(t.id)}
          >
            Hoá đơn {t.no}
            {t.lines.length > 0 && <span className="ml-1 opacity-80">({t.lines.length})</span>}
          </button>
          {tabs.length > 1 && !isLocked(t) && (
            <button
              aria-label={`Đóng hoá đơn ${t.no}`}
              className="py-1 pr-2 opacity-70 hover:opacity-100"
              onClick={() => askOrRun('close', t)}
            >
              <X className="size-3.5" />
            </button>
          )}
        </div>
      ))}
      <Button
        size="icon-sm"
        variant="outline"
        aria-label="Thêm hoá đơn"
        title={tabs.length >= MAX_TABS ? `Tối đa ${MAX_TABS} hoá đơn` : 'Thêm hoá đơn'}
        disabled={tabs.length >= MAX_TABS}
        onClick={newTab}
      >
        <Plus />
      </Button>
      {active && active.lines.length > 0 && !isLocked(active) && (
        <Button size="sm" variant="destructive" className="ml-auto" onClick={() => askOrRun('clear', active)}>
          <Trash2 /> Xoá giỏ
        </Button>
      )}

      <ConfirmDialog
        open={pending !== null}
        onOpenChange={(open) => !open && setPending(null)}
        title={pending?.kind === 'close' ? `Đóng hoá đơn ${pending.tab.no}?` : 'Xoá hết hàng trong giỏ?'}
        description={pending && `Hoá đơn ${pending.tab.no} đang có ${pending.tab.lines.length} dòng hàng. Thao tác này không hoàn tác được.`}
        confirmLabel={pending?.kind === 'close' ? 'Đóng hoá đơn' : 'Xoá giỏ'}
        destructive
        onConfirm={() => {
          if (!pending) return
          if (pending.kind === 'close') closeTab(pending.tab.id)
          else resetTab(pending.tab.id)
          setPending(null)
        }}
      />
    </div>
  )
}
