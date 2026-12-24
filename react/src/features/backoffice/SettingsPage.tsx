// [2026-11-25 Võ Hoàng] Màn Cài đặt (thay pos-settings.php): thông tin cửa hàng in lên phiếu, lưu option của website (đóng góp)
import { useState, type FormEvent } from 'react'
import { Save } from 'lucide-react'
import { toast } from 'sonner'
import { useSaveStoreSettings, useStoreSettings } from '@/api/hooks/wpPages'
import type { StoreSettings } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { PageShell } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { useDirtyGuard } from '@/shared/overlay/useDirtyGuard'

// Như trang cũ: tên cửa hàng (trống = tên WordPress), số điện thoại, giờ mở cửa — in lên phiếu bán và hoá đơn; website / logo giữ nguyên
// giá trị đang có. Lưu xong trang cũ tải lại màn bán để đầu trang nhận tên mới — ở đây hỏi qua nút "Tải lại" (giỏ đang làm vẫn giữ).
// Bỏ: khối "Cỡ chữ & phông chữ" (lưu theo máy, chỉ áp cho màn cũ — máy bán React không nạp pos-font-scale.js).

type Draft = Pick<StoreSettings, 'storeName' | 'storePhone' | 'storeHours'>

export default function SettingsPage() {
  const q = useStoreSettings()
  return (
    <PageShell title="Cài đặt">
      <PageState ready={!!q.data} error={q.error} errorTitle="Không tải được cấu hình" onRetry={() => void q.refetch()} loadingText="Đang tải cấu hình…">
        {q.data && <StoreForm key={JSON.stringify(q.data)} data={q.data} />}
      </PageState>
    </PageShell>
  )
}

function StoreForm({ data }: { data: StoreSettings }) {
  const save = useSaveStoreSettings()
  const [d, setD] = useState<Draft>({ storeName: data.storeName, storePhone: data.storePhone, storeHours: data.storeHours })
  const set = (k: keyof Draft) => (e: { target: { value: string } }) => setD((x) => ({ ...x, [k]: e.target.value }))
  const dirty = d.storeName !== data.storeName || d.storePhone !== data.storePhone || d.storeHours !== data.storeHours
  // Khoá lưu đồng bộ (Enter + bấm nút cùng lúc chỉ gửi một lần); còn thay đổi chưa lưu thì cảnh báo khi rời / tải lại trang.
  const saving = useSubmitGuard()
  useDirtyGuard({ dirty, onClose: () => {}, beforeUnload: true })

  function submit(e: FormEvent) {
    e.preventDefault()
    void saving.run(async () => {
      try {
        await save.mutateAsync({ storeName: d.storeName.trim(), storePhone: d.storePhone.trim(), storeHours: d.storeHours.trim() })
        toast.success('Đã lưu cấu hình.', {
          description: 'Tải lại máy bán để đầu trang và phiếu in nhận thông tin mới. Hoá đơn đang làm dở được giữ nguyên.',
          action: { label: 'Tải lại', onClick: () => (window.top ?? window).location.reload() },
        })
      } catch (err) {
        toast.error(`Lỗi khi lưu: ${(err as Error).message}`)
      }
    })
  }

  return (
    <form onSubmit={submit} className="max-w-3xl">
      <Card>
        <CardHeader>
          <CardTitle>Thông tin cửa hàng</CardTitle>
          <CardDescription>Tên / số điện thoại / giờ mở cửa hiển thị trên phiếu bán hàng và hoá đơn.</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4 md:grid-cols-2">
          <div className="space-y-1.5">
            <Label htmlFor="store-name">Tên cửa hàng</Label>
            <Input id="store-name" maxLength={200} placeholder={data.siteName} value={d.storeName} onChange={set('storeName')} />
            <p className="text-xs text-muted-foreground">Để trống để dùng tên WordPress hiện tại.</p>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="store-phone">Số điện thoại cửa hàng</Label>
            <Input id="store-phone" maxLength={50} placeholder="VD: 1900636605" value={d.storePhone} onChange={set('storePhone')} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="store-hours">Giờ mở cửa</Label>
            <Input id="store-hours" maxLength={100} placeholder="VD: 7h - 21h30" value={d.storeHours} onChange={set('storeHours')} />
          </div>
        </CardContent>
        <CardFooter className="justify-end">
          <Button type="submit" disabled={saving.busy || !dirty}>
            <Save /> {saving.busy ? 'Đang lưu...' : 'Lưu cấu hình'}
          </Button>
        </CardFooter>
      </Card>
    </form>
  )
}
