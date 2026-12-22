// [2026-12-02 Võ Hoàng] Nút "Nhật ký thay đổi" của màn Chuyển kho (gộp) — chỉ shop chưa nối kế toán (sổ website / HTsoft), như màn
// Phiếu chuyển kho cũ; mở sẵn khi vào bằng pos-internal-transfers#nhat-ky. Tách tệp riêng: nhánh không có nhật ký bỏ tệp này (đóng góp)
import { useState } from 'react'
import { BookOpen } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { TransferLogPanel } from './TransferLogPage'

export function TransferLogButton() {
  const [open, setOpen] = useState(() => typeof location !== 'undefined' && location.hash === '#nhat-ky')
  return (
    <>
      <Button size="sm" variant="outline" onClick={() => setOpen(true)} title="Xem nhật ký đồng bộ & thay đổi (10 ngày gần nhất)">
        <BookOpen /> Nhật ký thay đổi
      </Button>
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent restoreFocus className="max-h-[90vh] overflow-y-auto sm:max-w-5xl">
          <DialogHeader>
            <DialogTitle>Nhật ký thay đổi chuyển kho</DialogTitle>
            <DialogDescription>Ghi lại việc đồng bộ & can thiệp từ HTsoft và thao tác của shop. Tự lưu tối đa 10 ngày gần nhất.</DialogDescription>
          </DialogHeader>
          <TransferLogPanel />
        </DialogContent>
      </Dialog>
    </>
  )
}
