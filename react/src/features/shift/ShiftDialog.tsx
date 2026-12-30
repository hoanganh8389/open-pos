import { useEffect, useState } from 'react'
import { useBootstrap } from '@/application/useBootstrap'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { ShiftPanel } from './ShiftPage'
import { closeShiftDialog, promptOpenShiftOnce, useShiftDialog } from './shiftDialogStore'

// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: hộp thoại Mở ca / Chốt ca trên màn bán (thay tab "Chốt ca").
// Vào POS mà chi nhánh chưa có ca mở → tự bật hộp Mở ca một lần (6d-B: chỉ nhắc, đóng được; thanh toán vẫn đòi có ca). (đóng góp)

export function ShiftDialog() {
  const open = useShiftDialog((s) => s.open)
  const boot = useBootstrap()
  const hasShift = boot.data ? !!boot.data.openShift : undefined

  useEffect(() => {
    if (hasShift !== undefined) promptOpenShiftOnce(hasShift)
  }, [hasShift])

  // Vừa chốt xong (đang xem kết quả, in phiếu) thì vẫn là hộp Chốt ca dù bootstrap đã báo chưa có ca.
  const [justClosed, setJustClosed] = useState(false)
  const opening = hasShift === false && !justClosed
  const title = opening ? 'Mở ca' : 'Chốt ca'
  return (
    <Dialog open={open} onOpenChange={(o) => {
      if (o) return
      closeShiftDialog()
      setJustClosed(false)
    }}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-5xl" data-testid="shift-dialog">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>
            {opening ? 'Chi nhánh chưa có ca đang mở. Đếm tiền đầu ca trong két rồi mở ca để bán.' : 'Đếm két theo mệnh giá, xem việc còn dở rồi chốt ca.'}
          </DialogDescription>
        </DialogHeader>
        {open && (
          <ShiftPanel
            onReport={setJustClosed}
            onOpened={() => {
              setJustClosed(false)
              closeShiftDialog()
            }}
          />
        )}
      </DialogContent>
    </Dialog>
  )
}
