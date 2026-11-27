// [2026-11-27 05:30 PM Võ Hoàng] Xem nhanh PDF hoá đơn đã lên thuế (bán / điều chỉnh) ngay trong hộp xem lại đơn, phiếu hoàn (đóng góp)
import { useEffect, useState } from 'react'
import { Download } from 'lucide-react'
import { ApiError } from '@/api/client'
import type { EinvoicePdf } from '@/api/backofficeWp'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { ErrorState, LoadingState } from '@/shared/ui/states'

/** PDF base64 của plugin → Blob URL (thu hồi khi đóng). */
export function pdfBlobUrl(pdf: Pick<EinvoicePdf, 'file_bytes_base64' | 'mime_type'>): string {
  const bin = atob(pdf.file_bytes_base64)
  const bytes = new Uint8Array(bin.length)
  for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i)
  return URL.createObjectURL(new Blob([bytes], { type: pdf.mime_type || 'application/pdf' }))
}

export function EinvoicePdfDialog({ title, fileName, load, onClose }: { title: string; fileName: string; load: () => Promise<EinvoicePdf>; onClose: () => void }) {
  const [pdf, setPdf] = useState<{ url: string; name: string } | null>(null)
  const [error, setError] = useState<unknown>(null)

  useEffect(() => {
    let alive = true
    let made = ''
    load().then(
      (res) => {
        if (!alive) return
        if (!res.file_bytes_base64) {
          setError(new ApiError(502, { code: 'EMPTY_PDF', message: 'Server không trả về dữ liệu PDF.' }))
          return
        }
        made = pdfBlobUrl(res)
        setPdf({ url: made, name: res.file_name || fileName })
      },
      (e) => alive && setError(e),
    )
    return () => {
      alive = false
      if (made) URL.revokeObjectURL(made)
    }
  }, [load, fileName])

  function download() {
    if (!pdf) return
    const a = document.createElement('a')
    a.href = pdf.url
    a.download = pdf.name
    a.click()
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-4xl">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>Bản PDF hoá đơn đã phát hành trên Viettel.</DialogDescription>
        </DialogHeader>
        {error ? (
          <ErrorState title="Không lấy được file PDF hoá đơn." error={error} />
        ) : pdf ? (
          <iframe title={title} src={pdf.url} className="h-[65vh] w-full rounded-lg border" />
        ) : (
          <LoadingState />
        )}
        <DialogFooter>
          <Button variant="outline" disabled={!pdf} onClick={download}>
            <Download /> Tải PDF
          </Button>
          <Button onClick={onClose}>Đóng</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
