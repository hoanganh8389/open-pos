// [2026-11-25 Võ Hoàng] Màn Giao diện bán hàng (thay pos-shop-theme.php): chọn giao diện máy quầy của site (đóng góp)
import { useLayoutEffect, useRef, useState } from 'react'
import { CheckCircle2 } from 'lucide-react'
import { toast } from 'sonner'
import { useSaveShopTheme, useShopThemes } from '@/api/hooks/wpPages'
import type { ShopTheme } from '@/api/types'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { PageShell } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { cn } from '@/lib/utils'

// Như trang cũ: thẻ từng giao diện (ảnh / dải màu xem trước, tên, ghi chú, "Đang dùng"), "Quay lại mặc định", hỏi trước khi đổi vì phải
// tải lại cả máy bán: vỏ WP đọc giao diện đã lưu (TGS_POS_Shop_Theme::active → lớp khung + CSS) khi dựng trang /pos/. Đổi xong tải lại
// CỬA SỔ NGOÀI CÙNG (màn này nằm trong tab của máy bán). Giỏ hàng lưu IndexedDB nên hoá đơn làm dở vẫn còn.

/** Ô xem trước: có ảnh thì ảnh; không thì nền CSS của giao diện (gán qua ref — giá trị do website khai, không phải lớp có sẵn). */
function Preview({ theme }: { theme: ShopTheme }) {
  const ref = useRef<HTMLDivElement>(null)
  useLayoutEffect(() => {
    if (ref.current && !theme.previewUrl) ref.current.style.background = theme.previewBg
  }, [theme.previewUrl, theme.previewBg])
  if (theme.previewUrl) return <img src={theme.previewUrl} alt="" className="h-28 w-full rounded-t-lg object-cover" />
  return (
    <div ref={ref} className="flex h-28 w-full items-center justify-center rounded-t-lg bg-muted text-sm text-muted-foreground">
      {theme.previewBg ? '' : 'Nền trắng'}
    </div>
  )
}

export default function ShopThemePage() {
  const q = useShopThemes()
  const save = useSaveShopTheme()
  const [pending, setPending] = useState<ShopTheme | null>(null)
  const data = q.data

  // Khoá đồng bộ: bấm "Đổi và tải lại" hai lần liền chỉ gửi một lần (isPending của mutation cập nhật trễ một nhịp).
  const guard = useSubmitGuard()
  const busy = guard.busy || save.isPending
  function apply() {
    if (!pending) return
    const key = pending.key
    void guard.run(async () => {
      try {
        await save.mutateAsync(key)
        ;(window.top ?? window).location.reload()
      } catch (e) {
        toast.error((e as Error).message || 'Không lưu được.')
        setPending(null)
      }
    })
  }

  const defaultTheme = data?.themes.find((t) => t.key === data.defaultKey) ?? null
  return (
    <PageShell
      title="Giao diện bán hàng"
      actions={
        data && (
          <Button size="sm" variant="outline" disabled={data.saved === data.defaultKey || !defaultTheme} onClick={() => setPending(defaultTheme)}>
            Quay lại mặc định
          </Button>
        )
      }
    >
      <PageState ready={!!data} error={q.error} errorTitle="Không tải được danh sách giao diện" onRetry={() => void q.refetch()}>
        {data && (
          <>
            <div className="space-y-1 text-sm text-muted-foreground">
              <p>
                Chỉ đổi nền và màu của màn bán hàng. Cách bán, tính tiền và tồn kho không đổi. Lựa chọn này chỉ áp dụng cho{' '}
                <strong className="text-foreground">{data.siteName}</strong>, các website khác vẫn giữ giao diện riêng.
              </p>
              <p>
                Đây là giao diện của <strong className="text-foreground">máy bán hàng ở quầy</strong>. Mở bằng điện thoại hay máy tính bảng thì hệ thống tự
                chuyển sang bản dành cho màn đó, không làm đổi lựa chọn đã lưu ở đây.
              </p>
            </div>
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
              {data.themes.map((t) => {
                const active = t.key === data.saved
                return (
                  <Button
                    key={t.key}
                    type="button"
                    variant="outline"
                    aria-pressed={active}
                    onClick={() => !active && setPending(t)}
                    className={cn('h-auto flex-col items-stretch gap-0 whitespace-normal p-0 text-left', active && 'border-primary ring-2 ring-primary/40')}
                  >
                    <Preview theme={t} />
                    <span className="flex flex-col gap-1 p-3">
                      <span className="flex items-center gap-2 font-semibold">
                        {t.label}
                        {t.key === data.defaultKey && <Badge variant="secondary">mặc định</Badge>}
                      </span>
                      <span className="text-xs font-normal text-muted-foreground">{t.note}</span>
                      <span className={cn('mt-1 flex items-center gap-1 text-xs', active ? 'text-primary' : 'text-muted-foreground')}>
                        {active ? (
                          <>
                            <CheckCircle2 className="size-3.5" /> Đang dùng
                          </>
                        ) : (
                          'Chọn'
                        )}
                      </span>
                    </span>
                  </Button>
                )
              })}
            </div>
          </>
        )}
      </PageState>

      <AlertDialog open={pending !== null} onOpenChange={(o) => !o && !busy && setPending(null)}>
        <AlertDialogContent restoreFocus>
          <AlertDialogHeader>
            <AlertDialogTitle>Đổi giao diện bán hàng?</AlertDialogTitle>
            <AlertDialogDescription>
              Chuyển sang <strong>{pending?.label}</strong>. Màn bán hàng sẽ được tải lại ngay để áp dụng. Hoá đơn đang làm dở được giữ nguyên.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={busy}>Để sau</AlertDialogCancel>
            <AlertDialogAction
              disabled={busy}
              onClick={(e) => {
                e.preventDefault()
                apply()
              }}
            >
              {busy ? 'Đang đổi…' : 'Đổi và tải lại'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </PageShell>
  )
}
