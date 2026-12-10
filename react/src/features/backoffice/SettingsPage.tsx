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

  function submit(e: FormEvent) {
    e.preventDefault()
    save.mutate(
      { storeName: d.storeName.trim(), storePhone: d.storePhone.trim(), storeHours: d.storeHours.trim() },
      {
        onSuccess: () =>
          toast.success('Đã lưu cấu hình.', {
            description: 'Tải lại máy bán để đầu trang và phiếu in nhận thông tin mới. Hoá đơn đang làm dở được giữ nguyên.',
            action: { label: 'Tải lại', onClick: () => (window.top ?? window).location.reload() },
          }),
        onError: (err) => toast.error(`Lỗi khi lưu: ${(err as Error).message}`),
      },
    )
  }

  return (
    <form onSubmit={submit} className="max-w-3xl">
      <Card>
        <CardHeader>
          <CardTitle>Thông tin cửa hàng</CardTitle>
          {/* [2026-12-10 Võ Hoàng] NT-BH-113: tên + SĐT mỗi shop in trên bill; logo + website / Facebook chung khai ở BH17 kế toán (đóng góp) */}
          <CardDescription>Tên / số điện thoại / giờ mở cửa in trên đầu bill của shop này. Logo và website / Facebook chung cả công ty khai ở Cài đặt bán hàng (BH17) bên kế toán.</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4 md:grid-cols-2">
          <div className="space-y-1.5">
            <Label htmlFor="store-name">Tên cửa hàng</Label>
            <Input id="store-name" maxLength={200} placeholder={data.siteName} value={d.storeName} onChange={set('storeName')} />
            <p className="text-xs text-muted-foreground">Để trống thì bill in tên chi nhánh.</p>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="store-phone">Số điện thoại cửa hàng</Label>
            <Input id="store-phone" maxLength={50} placeholder="VD: 0281234567 — trống thì bill không in" value={d.storePhone} onChange={set('storePhone')} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="store-hours">Giờ mở cửa</Label>
            <Input id="store-hours" maxLength={100} placeholder="VD: 7h - 21h30" value={d.storeHours} onChange={set('storeHours')} />
          </div>
        </CardContent>
        <CardFooter className="justify-end">
          <Button type="submit" disabled={save.isPending || !dirty}>
            <Save /> {save.isPending ? 'Đang lưu...' : 'Lưu cấu hình'}
          </Button>
        </CardFooter>
      </Card>
    </form>
  )
}
