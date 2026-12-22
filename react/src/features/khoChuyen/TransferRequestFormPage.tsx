import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { useDirtyGuard } from '@/shared/overlay/useDirtyGuard'
// [2026-11-25 Võ Hoàng] Màn "Tạo / sửa đề nghị chuyển kho" thay trang pos-transfer-request-create (đóng góp)
import { type KeyboardEvent, type RefObject, useEffect, useId, useRef, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { FileUp, List, Loader2, Save, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { deNghi, type RequestBranch, type RequestCustomer, type RequestFormOptions, type RequestProduct } from '@/api/deNghi'
import { useRequestFormOptions, useSaveTransferRequest } from '@/api/hooks/deNghi'
import { khoChuyen } from '@/api/khoChuyen'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { LineHeadCells, UnitCell } from '@/shared/ui/LineUnitCells'
import { stockInUnit } from '@/shared/ui/lineUnits'
import { Textarea } from '@/components/ui/textarea'
// [2026-12-03 Võ Hoàng] form chung hai phiếu: bố cục 2 block, ô chỉ đọc xám, mở hộp không tự focus ô đầu (đóng góp)
import { DocField as Field, DocFormFooter, DocFormLayout, DocLinesTable, ReadOnlyInput } from '@/shared/ui/DocFormLayout'
import { keepDialogFocus } from '@/shared/ui/docForm'
import { cn } from '@/lib/utils'
import { EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { ErrorState, LoadingState, PageState } from '@/shared/ui/states'
import { num } from './khoChuyen'
import { pageTabs, useCurrentPageTab } from '@/features/sale/legacy/pageTabs'
import {
  FORM_ROUTE, backToList, branchLabel, editIdFromParam, filterBranches, headerFromDetail, isExactCode, linePrice, maxQty, newLine, openList,
  pickProduct, qtyOf, requestInput, resolveBranch, setQty, setUnit, sortByStock, stockOf, submitProblem, type FormHeader, type FormLine,
} from './requestForm'
import { TransferRequestImportDialog } from './TransferRequestImportDialog'
// [2026-12-17 10:00 AM Võ Hoàng] NGHIEM-THU — NT-BH-131: ô Lô (tự lấy hạn gần trước / Chọn lô), không gõ tay (đóng góp)
import { LoCell } from './ChonLo'

// Như trang cũ (templates/front/pos-transfer-request.php): chi nhánh gửi (nguồn) + nhân viên (chỉ đọc), gửi tới chi nhánh (gõ mã /
// tên, chọn từ gợi ý), khách hàng (tìm danh bạ toàn quốc từ 2 ký tự), lý do xuất (mặc định XCKho), ghi chú; tìm sản phẩm (SKU /
// tên, quét mã khớp duy nhất thì thêm ngay, ↑↓ Enter Esc), "Cho phép trùng mã hàng" (nhiều lô / HSD), nhập Excel; lưới dòng hàng
// (SL không vượt tồn trừ các dòng cùng mã, ghi chú, số lô, hạn dùng). Lưu qua REST tgs-pos/v1/transfer-requests — đúng AJAX cũ
// tgs_pos_poa_create_request / _update_request (máy chủ kiểm lại tồn). Lưu xong về danh sách (đã làm mới).
// Mỗi phiếu một tab (tham số tab = po_id hoặc "new"): chuyển tab không mất phần đang soạn; lưu xong đóng đúng tab này. Tab còn thay
// đổi chưa lưu thì thanh tab hỏi lại khi đóng. Mở thẳng /pos/transfer-request-form?edit_po_id=… (ngoài máy bán) vẫn được.
// [2026-11-26 Võ Hoàng] Chốt 26/11 (đóng góp): (1) shop POS React: cột Tồn + kiểm lại tồn khi lưu = tồn kế toán kho bán (như màn bán),
// kế toán không trả lời thì báo lỗi, không lưu; (2) "Gửi tới chi nhánh" là hộp chọn có tìm (tên / mã, ↑↓ Enter Esc), danh sách = chi
// nhánh cùng cha + chi nhánh cha theo cơ cấu kế toán (kế toán không trả lời / POS cũ: danh mục chi nhánh website); (3) khách hàng
// không bắt buộc.

export default function TransferRequestFormPage() {
  const tab = useCurrentPageTab()
  const inTab = tab?.route === FORM_ROUTE
  const [params] = useSearchParams()
  const linkedId = inTab ? tab.param : params.get('edit_po_id') ?? undefined
  const editId = editIdFromParam(linkedId)
  const invalidLink = !!linkedId && linkedId !== '0' && !(inTab && linkedId === 'new') && editId === 0
  const options = useRequestFormOptions()
  const submitGuard = useSubmitGuard()
  return (
    <PageShell
      title={editId > 0 || invalidLink ? 'Sửa phiếu đề nghị điều chuyển' : 'Tạo phiếu đề nghị điều chuyển'}
      actions={
        <Button size="sm" variant="outline" onClick={openList}>
          <List /> Danh sách phiếu
        </Button>
      }
    >
      {invalidLink ? <ErrorState title="Mã phiếu đề nghị điều chuyển không hợp lệ." /> : <PageState ready={!!options.data} error={options.error} errorTitle="Không thể tải dữ liệu chi nhánh." onRetry={() => void options.refetch()}>
        {options.data && <RequestForm key={editId} editId={editId} tabId={inTab ? tab.id : undefined} options={options.data} submitGuard={submitGuard} />}
      </PageState>}
    </PageShell>
  )
}

/**
 * [2026-12-02 Võ Hoàng] Form tạo / sửa đề nghị trong MODAL — cùng khuôn hộp thoại "Tạo phiếu xuất điều chỉnh mới" (AdjustmentExportPage
 * CreateDialog): Dialog + tiêu đề + mô tả, thân form dùng lại nguyên RequestForm. Màn "Phiếu chuyển kho" mở hộp này thay cho tab form;
 * lưu xong đóng hộp, danh sách tự làm mới (lưu làm mới mọi truy vấn 'khoChuyen'). Đang lưu thì không đóng được. Bấm ra ngoài hay Esc
 * trong ô nhập (đóng gợi ý chi nhánh / sản phẩm) không đóng hộp — tránh mất phần đang soạn; đóng bằng nút X. Tab / đường dẫn cũ
 * transfer-request-form vẫn mở form dạng trang như trước (đóng góp)
 */
export function TransferRequestFormDialog({ editId = 0, code, onClose }: { editId?: number; code?: string | null; onClose: () => void }) {
  const options = useRequestFormOptions()
  const submitGuard = useSubmitGuard()
  const [dirty, setDirty] = useState(false)
  // Đóng bằng nút X khi phiếu đang soạn dở → hỏi lại (Esc trong ô nhập và bấm ra ngoài vẫn bị chặn như trước).
  const guard = useDirtyGuard({ dirty, onClose, isBusy: submitGuard.isPending })
  return (
    <Dialog open onOpenChange={guard.onOpenChange}>
      {/* [2026-12-17 Võ Hoàng] Cột lưới của hộp co theo bề rộng hộp (minmax 0): bảng dòng hàng (cột Lô, Ghi chú rộng) cuộn ngang
          trong khung bảng, không đẩy cả hộp rộng ra làm khối "Tìm sản phẩm" tràn mép và hộp phải cuộn ngang (đóng góp) */}
      <DialogContent restoreFocus
        className="max-h-[90vh] grid-cols-[minmax(0,1fr)] overflow-auto sm:max-w-6xl"
        aria-describedby={undefined}
        onInteractOutside={(e) => e.preventDefault()}
        // [2026-12-03 Võ Hoàng] mở hộp không tự đặt con trỏ vào ô đầu (ô chỉ đọc) (đóng góp)
        onOpenAutoFocus={keepDialogFocus}
        onEscapeKeyDown={(e) => {
          if (e.target instanceof HTMLElement && e.target.closest('input, textarea, select')) e.preventDefault()
        }}
      >
        <DialogHeader>
          <DialogTitle>{editId > 0 ? `Sửa phiếu đề nghị điều chuyển ${code ?? ''}`.trim() : 'Tạo phiếu đề nghị điều chuyển'}</DialogTitle>
        </DialogHeader>
        <PageState ready={!!options.data} error={options.error} errorTitle="Không thể tải dữ liệu chi nhánh." onRetry={() => void options.refetch()}>
          {options.data && <RequestForm key={editId} editId={editId} options={options.data} submitGuard={submitGuard} onSaved={onClose} onDirtyChange={setDirty} />}
        </PageState>
        {guard.dialog}
      </DialogContent>
    </Dialog>
  )
}

type Initial = { header: FormHeader; lines: FormLine[] }

const emptyHeader: FormHeader = { branchText: '', branch: null, khCode: '', khName: '', reason: 'XCKho', note: '' }

/** Nạp phiếu sửa: đầu phiếu + từng dòng (tra lại hàng để có ĐVT, đơn giá, tồn hiện tại) — như poaLoadEditRequest. */
async function loadEdit(editId: number, options: RequestFormOptions, signal?: AbortSignal): Promise<Initial> {
  const d = await khoChuyen.request(editId, signal)
  if (!d.header?.editable) throw new Error('Phiếu không còn đủ điều kiện để sửa.')
  const lines: FormLine[] = []
  for (const item of d.items ?? []) {
    const sku = String(item.product_sku ?? '')
    // Tồn hiện tại lấy lại qua ô tìm hàng (cùng nguồn với cột Tồn: kế toán ở shop POS React). Lỗi đọc tồn → không mở form sửa.
    const product = (await deNghi.products(sku, signal)).find((r) => isExactCode(r, sku)) ?? null
    lines.push(
      newLine({
        ...(product ?? {}),
        sku,
        name: String(item.product_name || product?.name || ''),
        stock: product ? stockOf(product) : 0,
        quantity: Number(item.quantity || 0),
        note: String(item.note ?? ''),
        lot_no: String(item.lot_no ?? ''),
        exp_date: String(item.exp_date ?? ''),
      }),
    )
  }
  return { header: headerFromDetail(d, options.branches ?? []), lines }
}

function RequestForm({ editId, tabId, options, onSaved, submitGuard, onDirtyChange }: { editId: number; tabId?: string; options: RequestFormOptions; onSaved?: () => void; submitGuard: ReturnType<typeof useSubmitGuard>; onDirtyChange?: (dirty: boolean) => void }) {
  const edit = useQuery({
    queryKey: ['deNghi', 'edit', editId],
    queryFn: ({ signal }) => loadEdit(editId, options, signal),
    enabled: editId > 0,
    gcTime: 0,
    retry: false,
  })
  if (editId <= 0) return <FormBody editId={0} tabId={tabId} options={options} initial={{ header: emptyHeader, lines: [] }} onSaved={onSaved} submitGuard={submitGuard} onDirtyChange={onDirtyChange} />
  if (edit.isPending) return <LoadingState>Đang tải phiếu…</LoadingState>
  return (
    <>
      {edit.error && <ErrorState title="Không thể tải phiếu." error={edit.error} onRetry={() => void edit.refetch()} />}
      <FormBody editId={editId} tabId={tabId} options={options} initial={edit.data ?? { header: emptyHeader, lines: [] }} blocked={!!edit.error} onSaved={onSaved} submitGuard={submitGuard} onDirtyChange={onDirtyChange} />
    </>
  )
}

function FormBody({ editId, tabId, options, initial, blocked, onSaved, submitGuard, onDirtyChange }: { editId: number; tabId?: string; options: RequestFormOptions; initial: Initial; blocked?: boolean; onSaved?: () => void; submitGuard: ReturnType<typeof useSubmitGuard>; onDirtyChange?: (dirty: boolean) => void }) {
  const uid = useId()
  const branches = options.branches ?? []
  const reasons = options.reasons ?? []
  const save = useSaveTransferRequest(editId)
  const [head, setHead] = useState<FormHeader>(initial.header)
  const [lines, setLines] = useState<FormLine[]>(initial.lines)
  // NT-BH-131: lô còn tồn theo các mã trên phiếu (hạn gần trước).
  const loSkus = [...new Set(lines.map((l) => l.sku.trim()).filter(Boolean))].sort()
  const lots = useQuery({ queryKey: ['de-nghi-lots', loSkus.join(',')], queryFn: ({ signal }) => deNghi.lots(loSkus, signal), enabled: loSkus.length > 0, staleTime: 30_000 })
  const [allowDup, setAllowDup] = useState(true)
  const [importOpen, setImportOpen] = useState(false)
  const [saved, setSaved] = useState(false)
  const qtyRefs = useRef(new Map<number, HTMLInputElement>())
  const searchRef = useRef<HTMLInputElement>(null)
  // Báo thanh tab khi form có thay đổi chưa lưu (đóng tab sẽ hỏi lại, chạm trần 10 tab không tự bỏ); lưu xong / gỡ form thì xoá cờ.
  // So với trạng thái lúc form mở (initial có thể là đối tượng mới mỗi lần vẽ — không so trực tiếp).
  const [opened] = useState(() => ({ head, lines }))
  const dirty = !saved && (head !== opened.head || lines !== opened.lines)
  useEffect(() => {
    if (tabId) pageTabs.setDirty(tabId, dirty)
    onDirtyChange?.(dirty)
  }, [tabId, dirty, onDirtyChange])
  useEffect(() => () => onDirtyChange?.(false), [onDirtyChange])
  useEffect(() => () => void (tabId && pageTabs.setDirty(tabId, false)), [tabId])

  const source = String(options.source_branch || options.current_shop_name || '') + (options.source_kho ? ` — kho ${options.source_kho}` : '')
  const staff = !options.nv_mapped ? '⚠ Chưa gán nhân viên cho tài khoản này' : String(options.nv_name || '') || '(đã gán — không đọc được tên)'
  const set = (patch: Partial<FormHeader>) => setHead((h) => ({ ...h, ...patch }))

  function pick(row: RequestProduct): boolean {
    const r = pickProduct(lines, row, allowDup)
    if (!r) return false
    if ('error' in r) {
      toast.error(r.error)
      return false
    }
    setLines(r.lines)
    if (r.focus !== undefined) {
      const key = r.focus
      setTimeout(() => {
        const el = qtyRefs.current.get(key)
        el?.focus()
        el?.select()
      })
    }
    return true
  }

  function submit() {
    const branch = head.branch ?? resolveBranch(branches, head.branchText)
    const h = { ...head, branch }
    setHead(h)
    const bad = submitProblem(h, lines)
    if (bad) return void toast.error(bad)
    void submitGuard.run(async () => {
      try {
        const res = await save.mutateAsync(requestInput(h, lines))
        setSaved(true)
        toast.success(editId > 0 ? res.message || 'Đã cập nhật phiếu.' : `Đã tạo phiếu ${res.po_code ?? ''}`.trim())
        // [2026-12-02 Võ Hoàng] trong modal: đóng hộp (danh sách đã làm mới); trong tab / trang: về danh sách như cũ (đóng góp)
        if (onSaved) onSaved()
        else backToList(tabId)
      } catch (e) {
        toast.error(e instanceof Error && e.message ? e.message : 'Có lỗi xảy ra.')
      }
    })
  }

  const branchPicked = head.branch
    ? { text: `${head.branch.name || head.branch.code} — mã "${head.branch.code}"`, cls: 'text-success' }
    : head.branchText.trim()
      ? { text: '⚠ chưa khớp chi nhánh — chọn từ gợi ý', cls: 'text-destructive' }
      : { text: '— chưa chọn —', cls: '' }

  return (
    // Không dùng <form>: như trang cũ, Enter ở các ô (quét mã, chọn khách) không lưu phiếu.
    <div className="flex flex-col gap-3">
      {/* [2026-12-03 Võ Hoàng] bố cục chung DocFormLayout (cùng form Tạo phiếu xuất điều chỉnh); ô chỉ đọc nền xám (đóng góp) */}
      <DocFormLayout
        info={
          <>
            <Field id={`${uid}-src`} label="Chi nhánh gửi (nguồn)">
              <ReadOnlyInput id={`${uid}-src`} value={source} />
            </Field>
            <Field id={`${uid}-nv`} label="Nhân viên">
              <ReadOnlyInput id={`${uid}-nv`} value={staff} placeholder="—" />
            </Field>
            <Field
              id={`${uid}-branch`}
              label="Gửi tới chi nhánh *"
              hint={
                <>
                  Đã chọn: <span className={cn('font-medium', branchPicked.cls)}>{branchPicked.text}</span>
                  {options.branches_note && <span className="block text-warning">{options.branches_note}</span>}
                </>
              }
            >
              <BranchCombobox
                id={`${uid}-branch`}
                branches={branches}
                text={head.branchText}
                onText={(branchText) => set({ branchText, branch: resolveBranch(branches, branchText) })}
                onPick={(b) => {
                  set({ branchText: branchLabel(b), branch: b })
                  // [2026-12-03 Võ Hoàng] chọn xong chi nhánh nhận → con trỏ sang ô tìm sản phẩm (đóng góp)
                  setTimeout(() => searchRef.current?.focus())
                }}
              />
            </Field>
            <CustomerPicker id={`${uid}-kh`} code={head.khCode} name={head.khName} onPick={(khCode, khName) => set({ khCode, khName })} />
            <Field id={`${uid}-reason`} label="Lý do xuất">
              <Select id={`${uid}-reason`} className="w-full" value={head.reason} onChange={(e) => set({ reason: e.target.value })}>
                {(reasons.length ? reasons : [{ code: 'XCKho', label: 'Xuất chuyển kho' }]).map((r) => (
                  <option key={r.code} value={r.code}>
                    {r.code + (r.label ? ` — ${r.label}` : '')}
                  </option>
                ))}
              </Select>
            </Field>
            <Field id={`${uid}-note`} label="Ghi chú phiếu" className="md:col-span-2">
              <Textarea id={`${uid}-note`} rows={1} value={head.note} placeholder="Ghi chú bổ sung (nếu có)" onChange={(e) => set({ note: e.target.value })} />
            </Field>
          </>
        }
        searchActions={
          <Button type="button" size="sm" variant="outline" onClick={() => setImportOpen(true)}>
            <FileUp /> Nhập Excel
          </Button>
        }
        search={
          <>
            <ProductSearch inputRef={searchRef} onPick={pick} />
            <Label className="font-normal">
              <Checkbox checked={allowDup} onCheckedChange={(v) => setAllowDup(v === true)} /> Cho phép trùng mã hàng{' '}
              <span className="text-xs text-muted-foreground">(dùng cho nhiều lô/HSD)</span>
            </Label>
          </>
        }
      />

      {/* [2026-12-17 Võ Hoàng] Bảng dòng hàng + nút lưu dùng chung với Tạo phiếu xuất điều chỉnh (DocLinesTable / DocFormFooter):
          nút nằm ngoài khung bảng, trong hộp là dải chân hộp (đóng góp) */}
      <DocLinesTable>
        <TableHeader className="sticky top-0 z-10 bg-card">
          <TableRow>
            <LineHeadCells />
            <TableHead className="text-right">Đơn giá</TableHead>
            <TableHead className="text-right">Thành tiền</TableHead>
            <TableHead className="min-w-36">Ghi chú</TableHead>
            <TableHead className="min-w-72">Lô</TableHead>
            <TableHead className="w-16" />
          </TableRow>
        </TableHeader>
        <TableBody>
          {lines.length === 0 && <EmptyRow colSpan={11}>Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.</EmptyRow>}
          {lines.map((l, i) => {
            const patch = (p: Partial<FormLine>) => setLines((ls) => ls.map((x) => (x.key === l.key ? { ...x, ...p } : x)))
            return (
              <TableRow key={l.key}>
                <TableCell className="text-muted-foreground">{i + 1}</TableCell>
                <TableCell>{l.sku}</TableCell>
                <TableCell>{l.name}</TableCell>
                <TableCell>
                  <Input
                    ref={(el) => {
                      if (el) qtyRefs.current.set(l.key, el)
                      else qtyRefs.current.delete(l.key)
                    }}
                    type="number"
                    min={0}
                    step={1}
                    max={maxQty(lines, l)}
                    aria-label={`Số lượng dòng ${i + 1}`}
                    className="w-28 min-w-28 pr-1 text-right"
                    placeholder="0"
                    value={l.quantity}
                    onChange={(e) => setLines((ls) => setQty(ls, l.key, e.target.value))}
                  />
                </TableCell>
                <TableCell>
                  <UnitCell units={l.units} value={l.unit} label={`ĐVT dòng ${i + 1}`} onChange={(u) => setLines((ls) => setUnit(ls, l.key, u))} />
                </TableCell>
                <TableCell className={cn('text-right font-bold', stockInUnit(l.stock, l.ratio) <= 0 && 'text-destructive')}>{num(stockInUnit(l.stock, l.ratio))}</TableCell>
                <TableCell className="text-right">{num(linePrice(l))}</TableCell>
                <TableCell className="text-right font-semibold">{num(qtyOf(l) * linePrice(l))}</TableCell>
                <TableCell>
                  <Input aria-label={`Ghi chú dòng ${i + 1}`} placeholder="Ghi chú" value={l.note} onChange={(e) => patch({ note: e.target.value })} />
                </TableCell>
                <TableCell>
                  <LoCell sku={l.sku} name={l.name} lots={lots.data?.get(l.sku.trim())} value={{ lot_no: l.lot_no, exp_date: l.exp_date }} onChange={(v) => patch(v)} label={`Chọn lô dòng ${i + 1}`} />
                </TableCell>
                <TableCell className="text-center">
                  <Button type="button" size="xs" variant="ghost" className="text-destructive" aria-label={`Xóa dòng ${i + 1}`} onClick={() => setLines((ls) => ls.filter((x) => x.key !== l.key))}>
                    <Trash2 /> Xóa
                  </Button>
                </TableCell>
              </TableRow>
            )
          })}
        </TableBody>
      </DocLinesTable>
      <DocFormFooter inDialog={!!onSaved}>
        <Button type="button" disabled={blocked || submitGuard.busy || saved} onClick={submit}>
          {submitGuard.busy ? <Loader2 className="animate-spin" /> : <Save />} {editId > 0 ? 'Lưu thay đổi' : 'Tạo phiếu đề nghị điều chuyển'}
        </Button>
      </DocFormFooter>

      <TransferRequestImportDialog
        open={importOpen}
        onOpenChange={setImportOpen}
        allowDuplicates={allowDup}
        onAllowDuplicatesChange={setAllowDup}
        lines={lines}
        search={(sku) => deNghi.products(sku)}
        onImport={(added) => setLines((ls) => [...ls, ...added])}
      />
    </div>
  )
}

/**
 * [2026-12-03 Võ Hoàng] Dòng trong hộp gợi ý không nhích xuống khi bấm (nút mặc định dịch 1px lúc nhấn): nhích làm danh sách tràn, hiện
 * thanh cuộn, chữ "(cấp trên)" xuống dòng và dòng bị đẩy khỏi chỗ chuột — khó bấm (đóng góp)
 */
const OPTION_STILL = 'active:not-aria-[haspopup]:translate-y-0'

/**
 * Ô "Gửi tới chi nhánh": hộp chọn có tìm (như select2). Bấm / gõ mở danh sách, gõ lọc theo tên hoặc mã (không phân biệt dấu); ↑ ↓ chọn
 * dòng, Enter lấy, Esc đóng. Mỗi dòng hiện tên + mã. Gõ đúng nhãn "mã - tên" hoặc đúng mã cũng khớp.
 */
function BranchCombobox({ id, branches, text, onText, onPick }: { id: string; branches: readonly RequestBranch[]; text: string; onText: (v: string) => void; onPick: (b: RequestBranch) => void }) {
  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [index, setIndex] = useState(0)
  const listId = `${id}-list`
  const rows = filterBranches(branches, query)

  function show(q: string) {
    setQuery(q)
    setIndex(0)
    setOpen(true)
  }

  function choose(b: RequestBranch) {
    onPick(b)
    setOpen(false)
  }

  function keys(e: KeyboardEvent<HTMLInputElement>) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault()
      if (!open) return show('')
      if (!rows.length) return
      const d = e.key === 'ArrowDown' ? 1 : -1
      setIndex((i) => (i + d + rows.length) % rows.length)
    } else if (e.key === 'Enter' && open && rows[index]) {
      e.preventDefault()
      choose(rows[index])
    } else if (e.key === 'Escape' && open) {
      e.preventDefault()
      setOpen(false)
    }
  }

  return (
    <div className="relative">
      <Input
        id={id}
        role="combobox"
        aria-expanded={open}
        aria-controls={listId}
        aria-autocomplete="list"
        aria-activedescendant={open && rows[index] ? `${listId}-${index}` : undefined}
        autoComplete="off"
        value={text}
        placeholder={branches.length ? 'Chọn hoặc gõ tên / mã chi nhánh...' : 'Không có chi nhánh để chọn'}
        onChange={(e) => {
          onText(e.target.value)
          show(e.target.value)
        }}
        onClick={() => !open && show('')}
        onKeyDown={keys}
        onBlur={() => setOpen(false)}
      />
      {open && (
        <div id={listId} role="listbox" aria-label="Danh sách chi nhánh nhận" className="absolute inset-x-0 top-full z-40 mt-1 max-h-64 overflow-x-hidden overflow-y-auto rounded-lg border bg-popover text-sm shadow-lg">
          {rows.length === 0 && <p className="px-3 py-2 text-muted-foreground">Không có chi nhánh khớp.</p>}
          {rows.map((b, i) => (
            <Button
              key={`${b.srid}-${b.code}`}
              id={`${listId}-${i}`}
              type="button"
              role="option"
              aria-selected={i === index}
              variant="ghost"
              className={cn('h-auto w-full justify-between gap-2 rounded-none border-b px-3 py-2 text-left font-normal whitespace-normal last:border-b-0', OPTION_STILL, i === index && 'bg-accent')}
              onMouseDown={(e) => e.preventDefault()}
              onMouseEnter={() => setIndex(i)}
              onClick={() => choose(b)}
            >
              <span className="font-medium">
                {b.name || b.code}
                {b.is_parent && <span className="ml-1 text-xs text-muted-foreground">(cấp trên)</span>}
              </span>
              <span className="shrink-0 text-xs text-muted-foreground">{b.code}</span>
            </Button>
          ))}
        </div>
      )}
    </div>
  )
}

/** Ô "Khách hàng" (không bắt buộc): gõ từ 2 ký tự → tìm danh bạ khách (trễ 300 ms), bấm một dòng để chọn; gõ lại thì bỏ lựa chọn cũ. */
function CustomerPicker({ id, code, name, onPick }: { id: string; code: string; name: string; onPick: (code: string, name: string) => void }) {
  const [text, setText] = useState(() => [code, name].filter(Boolean).join(' — '))
  const [box, setBox] = useState<{ state: 'loading' | 'error' | 'done'; rows: RequestCustomer[] } | null>(null)
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined)
  const req = useRef(0)

  function change(v: string) {
    setText(v)
    onPick('', '')
    clearTimeout(timer.current)
    const q = v.trim()
    if (q.length < 2) {
      req.current++
      return setBox(null)
    }
    timer.current = setTimeout(() => {
      const my = ++req.current
      setBox({ state: 'loading', rows: [] })
      deNghi.customers(q).then(
        (rows) => my === req.current && setBox({ state: 'done', rows }),
        () => my === req.current && setBox({ state: 'error', rows: [] }),
      )
    }, 300)
  }

  return (
    <Field id={id} label="Khách hàng" hint={<>Đang chọn: <span className="font-medium text-foreground">{code ? code + (name ? ` — ${name}` : '') : '— chưa chọn —'}</span></>}>
      <div className="relative">
        <Input id={id} value={text} placeholder="Tìm khách theo tên / SĐT / mã..." onChange={(e) => change(e.target.value)} onBlur={() => setBox(null)} />
        {box && (
          <div role="listbox" aria-label="Kết quả tìm khách" className="absolute inset-x-0 top-full z-40 mt-1 max-h-60 overflow-auto rounded-lg border bg-popover text-sm shadow-lg">
            {box.state === 'loading' && <p className="px-3 py-2 text-muted-foreground">Đang tìm khách...</p>}
            {box.state === 'error' && <p className="px-3 py-2 text-destructive">Lỗi tìm khách, thử lại.</p>}
            {box.state === 'done' && box.rows.length === 0 && <p className="px-3 py-2 text-muted-foreground">Không tìm thấy khách.</p>}
            {box.rows.map((r) => (
              <Button
                key={r.code}
                type="button"
                role="option"
                aria-selected={false}
                variant="ghost"
                className={cn('h-auto w-full justify-start rounded-none border-b px-3 py-2 text-left font-normal whitespace-normal last:border-b-0', OPTION_STILL)}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => {
                  onPick(r.code, r.name)
                  setText(r.code + (r.name ? ` — ${r.name}` : ''))
                  setBox(null)
                }}
              >
                <span>
                  <strong>{r.code}</strong> — {r.name}
                  {r.phone && <span className="text-muted-foreground"> ({r.phone})</span>}
                </span>
              </Button>
            ))}
          </div>
        )}
      </div>
    </Field>
  )
}

/** Ô tìm sản phẩm: trễ 220 ms, kết quả xếp tồn giảm dần; mã SKU / mã vạch khớp đúng MỘT hàng thì thêm ngay; ↑ ↓ Enter Esc. */
function ProductSearch({ inputRef, onPick }: { inputRef?: RefObject<HTMLInputElement | null>; onPick: (row: RequestProduct) => boolean }) {
  const [text, setText] = useState('')
  const [rows, setRows] = useState<RequestProduct[] | null>(null)
  const [index, setIndex] = useState(-1)
  const [loading, setLoading] = useState(false)
  const [failure, setFailure] = useState('')
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined)
  const req = useRef(0)

  function close() {
    setRows(null)
    setIndex(-1)
    setFailure('')
  }

  function choose(row: RequestProduct) {
    if (onPick(row)) {
      setText('')
      close()
    }
  }

  function change(v: string) {
    setText(v)
    clearTimeout(timer.current)
    const q = v.trim()
    timer.current = setTimeout(() => {
      const my = ++req.current
      if (!q) {
        setLoading(false)
        return close()
      }
      setLoading(true)
      deNghi.products(q).then(
        (found) => {
          if (my !== req.current) return
          setLoading(false)
          const exact = found.filter((r) => isExactCode(r, q))
          if (exact.length === 1) {
            close()
            if (onPick(exact[0]!)) setText('')
            return
          }
          const sorted = sortByStock(found)
          setRows(sorted.length ? sorted : null)
          setIndex(sorted.length ? 0 : -1)
        },
        (e: unknown) => {
          if (my !== req.current) return
          setLoading(false)
          close()
          // Shop POS React: kế toán không trả lời tồn → báo rõ, không hiện tồn website thay thế.
          setFailure(e instanceof Error && e.message ? e.message : 'Không tìm được sản phẩm, thử lại.')
        },
      )
    }, 220)
  }

  function keys(e: KeyboardEvent<HTMLInputElement>) {
    if (!rows?.length) return
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault()
      const d = e.key === 'ArrowDown' ? 1 : -1
      setIndex((i) => (i + d + rows.length) % rows.length)
    } else if (e.key === 'Enter' && index >= 0) {
      e.preventDefault()
      choose(rows[index]!)
    } else if (e.key === 'Escape') {
      close()
    }
  }

  return (
    <div className="relative">
      <Input
        ref={inputRef}
        aria-label="Ô tìm sản phẩm"
        placeholder="Nhập SKU hoặc tên sản phẩm..."
        value={text}
        onChange={(e) => change(e.target.value)}
        onKeyDown={keys}
        onBlur={close}
      />
      {failure && !loading && (
        <p role="alert" className="mt-1 text-xs text-destructive">
          {failure}
        </p>
      )}
      {(loading || rows) && (
        <div role="listbox" aria-label="Kết quả tìm sản phẩm" className="absolute inset-x-0 top-full z-30 mt-1 max-h-72 overflow-y-auto rounded-lg border bg-popover shadow-lg">
          {loading && (
            <p role="status" className="flex items-center gap-2 px-3 py-2 text-sm text-muted-foreground">
              <Loader2 className="size-4 animate-spin" /> Đang tìm sản phẩm...
            </p>
          )}
          {rows?.map((r, i) => {
            const stock = stockOf(r)
            return (
              <Button
                key={`${r.sku}-${i}`}
                type="button"
                role="option"
                aria-selected={i === index}
                variant="ghost"
                className={cn('h-auto w-full flex-col items-start gap-0 rounded-none border-b px-3 py-2 text-left font-normal whitespace-normal last:border-b-0', OPTION_STILL, i === index && 'bg-accent')}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => choose(r)}
              >
                <span className="text-sm font-medium">{r.name}</span>
                <span className="text-xs text-muted-foreground">
                  SKU: {r.sku} | ĐVT: {r.unit || '-'} | Đơn giá: {num(r.unit_price)} | Tồn: <strong className={cn(stock <= 0 && 'text-destructive')}>{num(stock)}</strong>
                </span>
              </Button>
            )
          })}
        </div>
      )}
    </div>
  )
}
