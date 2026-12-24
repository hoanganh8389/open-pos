// [2026-11-25 Võ Hoàng] Form tạo / sửa phiếu chuyển tiền thay trang pos-money-transfer (đóng góp)
import { useEffect, useId, useState, type ReactNode } from 'react'
import { Save } from 'lucide-react'
import { useCashTransferForm, useSaveCashTransfer } from '@/api/hooks/wpQuy'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select } from '@/shared/ui/page'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { PageState } from '@/shared/ui/states'
import type { CashTransferForm, CashTransferSaveResult } from './api'
import { defaultDescription, formatAmountInput, optionLabel, parseAmount, resolveOption, transferInput, transferProblem } from './quy'
import { DateInput } from '@/shared/ui/date'

// Như trang cũ (templates/front/pos-money-transfer.php): chiều gửi (chi nhánh gửi, ngân hàng rút — trống = rút tiền mặt két), chiều
// nhận (chi nhánh nhận, ngân hàng nộp), số tiền, ngày chuyển (luôn hôm nay, khoá), ca, lý do chi / thu, số phiếu (tự cấp khi lưu),
// diễn giải (tự điền theo chi nhánh gửi tới khi người dùng tự gõ). Danh mục chi nhánh / ngân hàng / lý do lấy từ phần mềm kế toán.
// Lưu qua REST tgs-pos/v1/cash-transfers — đúng TGS_POS_Cash_Transfer_Service::save_transfer / update_transfer của AJAX cũ.

/** `editId` > 0: sửa phiếu (máy chủ chỉ cho phiếu lập hôm nay, đang chờ, kế toán chưa xác nhận). */
/** `onDirtyChange`: báo màn chứa form khi có / hết thay đổi chưa lưu (hộp thoại hỏi lại trước khi đóng, trang cảnh báo khi rời). */
export function TransferForm({ editId = 0, onSaved, footer, submitGuard, onDirtyChange }: { editId?: number | string; onSaved: (res: CashTransferSaveResult) => void; footer?: ReactNode; submitGuard: ReturnType<typeof useSubmitGuard>; onDirtyChange?: (dirty: boolean) => void }) {
  const q = useCashTransferForm(editId)
  return (
    <PageState ready={!!q.data} error={q.error} errorTitle="Không tải được form phiếu chuyển tiền" onRetry={() => void q.refetch()}>
      {q.data && <TransferFormBody key={editId} data={q.data} editId={editId} onSaved={onSaved} footer={footer} submitGuard={submitGuard} onDirtyChange={onDirtyChange} />}
    </PageState>
  )
}

function TransferFormBody({ data, editId, onSaved, footer, submitGuard, onDirtyChange }: { data: CashTransferForm; editId: number | string; onSaved: (r: CashTransferSaveResult) => void; footer?: ReactNode; submitGuard: ReturnType<typeof useSubmitGuard>; onDirtyChange?: (dirty: boolean) => void }) {
  const f = data.form
  // [2026-11-28 Võ Hoàng] NT-BH-054: phiếu ở kế toán có mã dạng chuỗi (uuid) — khác 0 / rỗng là đang sửa (đóng góp)
  const editing = !!data.edit_ct_id && String(data.edit_ct_id) !== '0'
  const uid = useId()
  const save = useSaveCashTransfer(editing ? data.edit_ct_id : 0)
  const [from, setFrom] = useState(f.from_code ?? '')
  const [fromBank, setFromBank] = useState(f.from_bank_code ?? '')
  const [to, setTo] = useState(f.to_code ?? '')
  const [toBank, setToBank] = useState(f.recv_bank_code ?? '')
  const [amount, setAmount] = useState(editing ? formatAmountInput(String(Math.round(f.amount ?? 0))) : '')
  const [shift, setShift] = useState(f.shift)
  const [reason, setReason] = useState(f.reason_code)
  const [recvReason, setRecvReason] = useState(f.recv_reason_code)
  // Phiếu mới: diễn giải tự đổi theo chi nhánh gửi tới khi người dùng tự gõ. Phiếu sửa: giữ nguyên diễn giải đã lưu.
  const [autoDesc, setAutoDesc] = useState(!editing)
  const [desc, setDesc] = useState(f.description ?? '')
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  // So với giá trị lúc mở form (diễn giải tự điền không tính là người dùng sửa). Lưu xong (msg.ok) thì hết bẩn.
  const [opened] = useState(() => ({ from, fromBank, to, toBank, amount, shift, reason, recvReason, desc }))
  const dirty =
    !msg?.ok &&
    (from !== opened.from || fromBank !== opened.fromBank || to !== opened.to || toBank !== opened.toBank || amount !== opened.amount ||
      shift !== opened.shift || reason !== opened.reason || recvReason !== opened.recvReason || (!autoDesc && desc !== opened.desc))
  useEffect(() => {
    onDirtyChange?.(dirty)
  }, [dirty, onDirtyChange])
  useEffect(() => () => onDirtyChange?.(false), [onDirtyChange])
  const branchList = `${uid}-branches`
  const bankList = `${uid}-banks`
  const noCatalog = !data.accounting_ready || data.branches.length === 0

  function changeFrom(v: string) {
    setFrom(v)
    if (autoDesc) setDesc(defaultDescription(resolveOption(data.branches, v), f.date))
  }

  function submit() {
    if (msg?.ok || submitGuard.isPending()) return
    const fromB = resolveOption(data.branches, from)
    const toB = resolveOption(data.branches, to)
    const n = parseAmount(amount)
    const bad = transferProblem(fromB, toB, n)
    if (bad) return setMsg({ ok: false, text: bad })
    void submitGuard.run(async () => {
      setMsg(null)
      try {
        const res = await save.mutateAsync(
          transferInput({
            from: fromB!,
            to: toB!,
            fromBank: resolveOption(data.banks, fromBank),
            toBank: resolveOption(data.banks, toBank),
            reason,
            recvReason,
            amount: n,
            date: f.date,
            shift,
            description: desc,
          }),
        )
        setMsg({ ok: true, text: res.message || 'Đã lưu.' })
        onSaved(res)
      } catch (e) {
        setMsg({ ok: false, text: e instanceof Error ? e.message : 'Lưu thất bại.' })
      }
    })
  }

  return (
    <form
      className="flex flex-col gap-4"
      autoComplete="off"
      onSubmit={(e) => {
        e.preventDefault()
        submit()
      }}
    >
      {data.edit_denied && !!editId && (
        <p role="alert" className="rounded-md border border-warning/50 bg-warning/10 px-3 py-2 text-sm">
          Phiếu này không còn sửa được (chỉ sửa được phiếu lập hôm nay, đang chờ và kế toán chưa xác nhận nhận tiền). Form dưới đây lập phiếu mới.
        </p>
      )}
      {noCatalog && (
        <p className="rounded-md border border-warning/50 bg-warning/10 px-3 py-2 text-sm">
          {!data.accounting_ready
            ? 'Chưa nối phần mềm kế toán (Quản trị → Kế toán → Cổng kế toán → Cài đặt) nên chưa có danh mục chi nhánh, ngân hàng, lý do.'
            : 'Không đọc được danh mục chi nhánh từ phần mềm kế toán (kiểm tra Docker kế toán đang chạy), tải lại trang sau.'}
        </p>
      )}

      <div className="grid gap-4 md:grid-cols-2">
        <fieldset className="flex flex-col gap-2 rounded-lg border p-3">
          <legend className="px-1 text-xs font-bold tracking-wide text-primary uppercase">Chuyển từ (chi nhánh gửi)</legend>
          <Field id={`${uid}-from`} label="Chi nhánh gửi *">
            <Input id={`${uid}-from`} list={branchList} value={from} onChange={(e) => changeFrom(e.target.value)} placeholder="Gõ mã/tên chi nhánh..." />
          </Field>
          <Field id={`${uid}-from-bank`} label="Ngân hàng gửi (rút)">
            <Input
              id={`${uid}-from-bank`}
              list={bankList}
              value={fromBank}
              onChange={(e) => setFromBank(e.target.value)}
              placeholder="Gõ mã/tên NH... (để trống nếu rút tiền mặt)"
            />
          </Field>
        </fieldset>
        <fieldset className="flex flex-col gap-2 rounded-lg border p-3">
          <legend className="px-1 text-xs font-bold tracking-wide text-success uppercase">Chuyển đến (chi nhánh nhận)</legend>
          <Field id={`${uid}-to`} label="Chi nhánh nhận *">
            <Input id={`${uid}-to`} list={branchList} value={to} onChange={(e) => setTo(e.target.value)} placeholder="Gõ mã/tên chi nhánh..." />
          </Field>
          <Field id={`${uid}-to-bank`} label="Ngân hàng nhận (nộp)">
            <Input id={`${uid}-to-bank`} list={bankList} value={toBank} onChange={(e) => setToBank(e.target.value)} placeholder="Gõ mã/tên ngân hàng..." />
          </Field>
        </fieldset>
      </div>

      <div className="grid gap-3 border-t pt-4 sm:grid-cols-2 lg:grid-cols-3">
        <Field id={`${uid}-amount`} label="Số tiền (VND) *">
          <Input
            id={`${uid}-amount`}
            inputMode="numeric"
            className="text-right"
            placeholder="0"
            value={amount}
            onChange={(e) => setAmount(formatAmountInput(e.target.value))}
          />
        </Field>
        <Field id={`${uid}-date`} label="Ngày chuyển">
          <DateInput id={`${uid}-date`} className="w-full" value={f.date} disabled label="Ngày chuyển là ngày hiện tại" onChange={() => undefined} />
        </Field>
        <Field id={`${uid}-shift`} label="Ca làm việc">
          <Select id={`${uid}-shift`} className="w-full" value={shift} onChange={(e) => setShift(e.target.value)}>
            {data.shifts.map((s) => (
              <option key={s} value={s}>
                {s}
              </option>
            ))}
          </Select>
        </Field>
        <Field id={`${uid}-reason`} label="Lý do (chi)">
          <Select id={`${uid}-reason`} className="w-full" value={reason} onChange={(e) => setReason(e.target.value)}>
            {data.reasons_chi.map((r) => (
              <option key={r.code} value={r.code}>
                {r.code + (r.name !== '' ? ` — ${r.name}` : '')}
              </option>
            ))}
          </Select>
        </Field>
        <Field id={`${uid}-recv-reason`} label="Lý do thu">
          <Select id={`${uid}-recv-reason`} className="w-full" value={recvReason} onChange={(e) => setRecvReason(e.target.value)}>
            {data.reasons_thu.map((r) => (
              <option key={r.code} value={r.code}>
                {r.code + (r.name !== '' ? ` — ${r.name}` : '')}
              </option>
            ))}
          </Select>
        </Field>
        <Field id={`${uid}-code`} label="Số phiếu (tự cấp khi lưu)">
          <Input id={`${uid}-code`} value={f.code_preview} readOnly className="bg-muted" />
        </Field>
      </div>

      <Field id={`${uid}-desc`} label="Diễn giải">
        <Input
          id={`${uid}-desc`}
          value={desc}
          onChange={(e) => {
            setAutoDesc(false)
            setDesc(e.target.value)
          }}
          placeholder="Mã shop Tên shop nộp tiền doanh số ngày dd/mm/yyyy"
        />
      </Field>

      <div className="flex flex-wrap items-center gap-3">
        <Button type="submit" disabled={submitGuard.busy || !!msg?.ok}>
          <Save /> {submitGuard.busy ? 'Đang lưu...' : editing ? 'Cập nhật phiếu' : 'Lưu phiếu (Chờ kế toán xác nhận)'}
        </Button>
        {footer}
        {msg && (
          <span role={msg.ok ? 'status' : 'alert'} className={msg.ok ? 'text-sm text-success' : 'text-sm text-destructive'}>
            {msg.text}
          </span>
        )}
      </div>

      <datalist id={branchList}>
        {data.branches.map((b) => (
          <option key={b.code} value={optionLabel(b)} />
        ))}
      </datalist>
      <datalist id={bankList}>
        {data.banks.map((b) => (
          <option key={b.code} value={optionLabel(b)} />
        ))}
      </datalist>
    </form>
  )
}

function Field({ id, label, children }: { id: string; label: string; children: ReactNode }) {
  return (
    <div className="flex flex-col gap-1.5">
      <Label htmlFor={id}>{label}</Label>
      {children}
    </div>
  )
}
