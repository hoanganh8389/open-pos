// [2026-11-25 Võ Hoàng] Màn "Cấu hình QR và bill bán hàng" thay modal #tgs-qr-config của màn cũ (đóng góp)
import { useEffect, useId, useMemo, useState, type ReactNode } from 'react'
import { CheckCircle2, ImageUp, Send } from 'lucide-react'
import { toast } from 'sonner'
import { ApiError } from '@/api/client'
import type { QrConfigState } from '@/api/backofficeWp'
import { useQrConfig, useSaveQrConfig } from '@/api/hooks/wpBackoffice'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { Empty, PageShell, Select } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { useDirtyGuard } from '@/shared/overlay/useDirtyGuard'
import { buildQrForm, formFromConfig, imageProblem, qrFormProblem, ROLE_SUGGESTIONS, type QrFiles, type QrFormValues } from './qrConfig'

// Như modal cũ (templates/front/partials/pos-qr-modal.php): hai ảnh bắt buộc (mã QR khách quét + phiếu bán hàng), người điền
// (họ tên, SĐT / Zalo, chức vụ), phần không bắt buộc (thông tin in trên phiếu, tài khoản ngân hàng), ghi chú, ô cam kết. Đã gửi
// lần trước thì chỉ cần bổ sung thứ còn thiếu; gửi lại thì quay về "chờ duyệt" (máy chủ lo). Lưu bằng lõi chung với modal cũ.

export default function QrConfigPage() {
  const q = useQrConfig()
  return (
    <PageShell title="Cấu hình QR và bill bán hàng">
      <PageState ready={!!q.data} error={q.error} errorTitle="Không tải được cấu hình QR" onRetry={() => void q.refetch()} loadingText="Đang tải cấu hình QR…">
        {q.data &&
          (q.data.canEdit ? (
            <QrConfigForm key={q.data.config.submitted_at || 'new'} state={q.data} />
          ) : (
            <Empty>Phiên đăng nhập đã hết hạn. Vui lòng tải lại trang rồi gửi lại.</Empty>
          ))}
      </PageState>
    </PageShell>
  )
}

function QrConfigForm({ state }: { state: QrConfigState }) {
  const { config, banks } = state
  const missing = Object.values(state.missing ?? {})
  const [v, setV] = useState<QrFormValues>(() => formFromConfig(config))
  const [files, setFiles] = useState<QrFiles>({})
  const [confirmed, setConfirmed] = useState(false)
  const [error, setError] = useState('')
  const save = useSaveQrConfig()
  // Khoá gửi đồng bộ (bấm hai lần trước khi nút kịp khoá vẫn chỉ gửi một yêu cầu); còn thay đổi chưa gửi thì cảnh báo khi rời trang.
  const sending = useSubmitGuard()
  const [initial] = useState(v)
  const [sent, setSent] = useState(false)
  useDirtyGuard({ dirty: !sent && (JSON.stringify(v) !== JSON.stringify(initial) || Object.keys(files).length > 0), onClose: () => {}, beforeUnload: true })
  const roleList = useId()
  const uid = useId()
  const set = (k: keyof QrFormValues) => (e: { target: { value: string } }) => setV((x) => ({ ...x, [k]: e.target.value }))

  async function submit() {
    const bad = imageProblem('Ảnh mã QR', files.qr_image) || imageProblem('Ảnh phiếu bán hàng', files.bill_image) || qrFormProblem(config, v, files, confirmed)
    if (bad) return setError(bad)
    setError('')
    await sending.run(async () => {
      try {
        const res = await save.mutateAsync(buildQrForm(v, files, confirmed))
        setSent(true)
        toast.success(res.message)
      } catch (e) {
        setError(e instanceof ApiError ? e.message : 'Không gửi được. Vui lòng thử lại.')
      }
    })
  }

  const bank = state.bankAccounts
  return (
    <div className="flex max-w-4xl flex-col gap-3">
      {/* [2026-11-28 08:50 PM Võ Hoàng] Thiếu tài khoản ngân hàng (tệp plugin TTCK) thì QR không chạy dù form đã gửi đủ (đóng góp) */}
      {bank?.ok === false && (
        <div role="alert" className="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">
          <p className="font-medium">Chưa có tài khoản ngân hàng nhận QR</p>
          <p className="mt-0.5">{bank.message}</p>
        </div>
      )}
      {missing.length > 0 ? (
        <div className="rounded-lg border border-warning/50 bg-warning/10 p-3 text-sm">
          <p className="font-medium">Cửa hàng còn thiếu:</p>
          <div className="mt-1 flex flex-wrap gap-1">
            {missing.map((m) => (
              <Badge key={m} variant="outline">
                {m}
              </Badge>
            ))}
          </div>
        </div>
      ) : (
        <div className="flex items-center gap-2 rounded-lg border border-success/40 bg-success/10 p-3 text-sm">
          <CheckCircle2 className="size-4 text-success" />
          <span>
            {bank?.ok === false ? 'Cửa hàng đã gửi đủ thông tin' : 'Đã gửi đủ thông tin'}
            {(config.submitter_name || config.submitted_by_name) && ` — ${config.submitter_name || config.submitted_by_name}`}
            {config.submitted_at && ` · ${config.submitted_at}`}. Cần đổi thì sửa rồi bấm Gửi lại.
          </span>
        </div>
      )}

      <div className="grid gap-3 md:grid-cols-2">
        <ImagePick
          title="1. Ảnh mã QR"
          placeholder="Mã QR khách quét"
          current={config.qr_image_url}
          file={files.qr_image}
          onPick={(f) => setFiles((x) => ({ ...x, qr_image: f }))}
        />
        <ImagePick
          title="2. Ảnh phiếu bán hàng"
          placeholder="Phiếu in ở quầy"
          current={config.bill_image_url}
          file={files.bill_image}
          onPick={(f) => setFiles((x) => ({ ...x, bill_image: f }))}
        />
      </div>

      <Card size="sm">
        <CardHeader>
          <CardTitle>3. Người điền thông tin</CardTitle>
          <CardDescription>Để bộ phận triển khai gọi lại khi thông tin có vấn đề.</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-3 md:grid-cols-3">
          <Field id={`${uid}-submitter_name`} label="Họ và tên" required>
            <Input id={`${uid}-submitter_name`} value={v.submitter_name} onChange={set('submitter_name')} autoComplete="off" />
          </Field>
          <Field id={`${uid}-contact_phone`} label="Số điện thoại / Zalo" required>
            <Input id={`${uid}-contact_phone`} value={v.contact_phone} onChange={set('contact_phone')} inputMode="tel" autoComplete="off" />
          </Field>
          <Field id={`${uid}-submitter_role`} label="Chức vụ tại cửa hàng" required>
            <Input
              id={`${uid}-submitter_role`}
              value={v.submitter_role}
              onChange={set('submitter_role')}
              list={roleList}
              placeholder="VD: Cửa hàng trưởng"
              autoComplete="off"
            />
            <datalist id={roleList}>
              {ROLE_SUGGESTIONS.map((r) => (
                <option key={r} value={r} />
              ))}
            </datalist>
          </Field>
        </CardContent>
      </Card>

      <Card size="sm">
        <CardHeader>
          <CardTitle>Thông tin trên phiếu &amp; tài khoản ngân hàng</CardTitle>
          <CardDescription>Không bắt buộc — biết thì điền giúp cho nhanh, không biết cứ để trống, bộ phận triển khai tự đọc từ ảnh.</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-3 md:grid-cols-3">
          <Field id={`${uid}-bill_shop_name`} label="Tên cửa hàng in trên phiếu" wide>
            <Input id={`${uid}-bill_shop_name`} value={v.bill_shop_name} onChange={set('bill_shop_name')} autoComplete="off" />
          </Field>
          <Field id={`${uid}-bill_phone`} label="SĐT in trên phiếu">
            <Input id={`${uid}-bill_phone`} value={v.bill_phone} onChange={set('bill_phone')} inputMode="tel" autoComplete="off" />
          </Field>
          <Field id={`${uid}-bill_address`} label="Địa chỉ in trên phiếu" wide>
            <Input id={`${uid}-bill_address`} value={v.bill_address} onChange={set('bill_address')} autoComplete="off" />
          </Field>
          <Field id={`${uid}-bank_pick`} label="Ngân hàng">
            <Select id={`${uid}-bank_pick`} aria-label="Ngân hàng" className="w-full" value={v.bank_pick} onChange={set('bank_pick')}>
              <option value="">— Chọn ngân hàng —</option>
              {banks.map((b) => (
                <option key={b.bin} value={b.bin}>
                  {b.name} ({b.code})
                </option>
              ))}
            </Select>
          </Field>
          <Field id={`${uid}-account_number`} label="Số tài khoản">
            <Input id={`${uid}-account_number`} value={v.account_number} onChange={set('account_number')} inputMode="numeric" autoComplete="off" />
          </Field>
          <Field id={`${uid}-account_holder`} label="Tên chủ tài khoản" wide>
            <Input id={`${uid}-account_holder`} value={v.account_holder} onChange={set('account_holder')} autoComplete="off" />
          </Field>
        </CardContent>
      </Card>

      <Card size="sm">
        <CardHeader>
          <CardTitle>4. Ghi chú / mong muốn của cửa hàng</CardTitle>
          <CardDescription>Không bắt buộc.</CardDescription>
        </CardHeader>
        <CardContent>
          <Textarea
            aria-label="Ghi chú"
            rows={3}
            value={v.shop_note}
            onChange={set('shop_note')}
            placeholder="Cửa hàng có góp ý, thắc mắc hay mong muốn gì về phần mềm mới thì viết ở đây..."
          />
        </CardContent>
      </Card>

      <Label className="items-start gap-2 leading-snug font-normal">
        <Checkbox checked={confirmed} onCheckedChange={(c) => setConfirmed(c === true)} aria-label="Cam kết thông tin đúng" />
        <span>
          Tôi xác nhận các thông tin và hình ảnh trên là <b>đúng của cửa hàng</b>, mã QR gửi lên đúng là mã khách đang quét tại quầy.
        </span>
      </Label>
      {error && (
        <p className="text-sm text-destructive" role="alert">
          {error}
        </p>
      )}
      <div>
        <Button onClick={() => void submit()} disabled={sending.busy}>
          <Send /> {sending.busy ? 'Đang gửi…' : missing.length ? 'Gửi thông tin' : 'Gửi lại'}
        </Button>
      </div>
    </div>
  )
}

function Field({ id, label, required, wide, children }: { id: string; label: string; required?: boolean; wide?: boolean; children: ReactNode }) {
  return (
    <div className={wide ? 'flex flex-col gap-1.5 md:col-span-2' : 'flex flex-col gap-1.5'}>
      <Label htmlFor={id}>
        {label}
        {required && <span className="text-destructive">*</span>}
      </Label>
      {children}
    </div>
  )
}

function ImagePick({
  title,
  placeholder,
  current,
  file,
  onPick,
}: {
  title: string
  placeholder: string
  current: string
  file?: File | null
  onPick: (f: File | null) => void
}) {
  const id = useId()
  const preview = useMemo(() => (file ? URL.createObjectURL(file) : ''), [file])
  useEffect(
    () => () => {
      if (preview) URL.revokeObjectURL(preview)
    },
    [preview],
  )
  const src = preview || current
  return (
    <Card size="sm">
      <CardHeader>
        <CardTitle className="flex items-center gap-2">
          {title} <span className="text-destructive">*</span>
          <Badge variant={src ? 'secondary' : 'outline'} className="ml-auto">
            {file ? 'Ảnh mới' : current ? 'Đã có' : 'Chưa có'}
          </Badge>
        </CardTitle>
      </CardHeader>
      <CardContent className="flex flex-col gap-2">
        <div className="flex h-48 items-center justify-center overflow-hidden rounded-lg border bg-muted/40">
          {src ? (
            <img src={src} alt={title} className="max-h-full max-w-full object-contain" />
          ) : (
            <span className="text-sm text-muted-foreground">{placeholder}</span>
          )}
        </div>
        <Label htmlFor={id} className="font-normal text-muted-foreground">
          <ImageUp className="size-4" /> {current || file ? 'Chọn ảnh khác' : 'Chọn ảnh'}
        </Label>
        <Input id={id} type="file" accept="image/jpeg,image/png,image/webp,image/gif" onChange={(e) => onPick(e.target.files?.[0] ?? null)} />
      </CardContent>
    </Card>
  )
}
