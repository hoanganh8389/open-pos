// [2026-11-25 Võ Hoàng] Màn Chính sách bán hàng (thay pos-selling-policies.php): chương trình đang hiệu lực từ Core kế toán (đóng góp)
import { useMemo, useState, type ReactNode } from 'react'
import { CalendarClock, Clock, Layers, Receipt, UserRound } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { useCorePolicies, usePolicyRegistry } from '@/api/hooks/wpPages'
import { useSession } from '@/api/session'
import { Badge } from '@/components/ui/badge'
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { useCatalog } from '@/features/catalog/useCatalog'
import { localBusinessDate } from '@/features/checkout/checkout'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { PageShell } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { expiryOf, policyNames, policyProducts, policyRow, policySheetRows, runningAt, searchPolicies, viDate, type PolicyRow } from './policyRows'
import { DateInput } from '@/shared/ui/date'

// Như trang cũ: ô tìm (mã, nội dung, SKU, chi nhánh…), số chương trình, bấm xem chi tiết, Xuất Excel.
// Khác: nguồn là Core kế toán (bản đang hiệu lực tại ngày chọn, chi nhánh của máy, kênh POS).
// [2026-12-03 Võ Hoàng] Chốt 03/12: Tên chương trình + Mô tả (BH18); chỉ hiện chương trình đang chạy tại ngày chọn (đóng góp)
// [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 2 (2a-A, 2b ①②③④): thay bảng bằng lưới thẻ cho thu ngân đọc + tư vấn — tên
// chương trình, nhãn loại, một câu nội dung, sản phẩm (tên + mã, tối đa 3), hạn còn N ngày / Sắp hết hạn, đơn từ, khung giờ / thứ, điều
// kiện khách, áp đồng thời / áp riêng. Bỏ khỏi giao diện JSON tham số, băm nội dung, khuôn luật, số bản (Excel giữ đủ cột). Bấm thẻ →
// hộp chi tiết gọn: đủ sản phẩm + điều kiện. Tên sản phẩm lấy từ danh mục lưu trên máy bán; tìm được theo tên sản phẩm (đóng góp)

/** Số sản phẩm hiện trên thẻ; còn lại "+n mã khác" (bấm thẻ xem đủ). */
const CARD_PRODUCTS = 3

export default function SellingPoliciesPage() {
  const branch = useSession((s) => s.branchCode)
  const [at, setAt] = useState(localBusinessDate())
  const [q, setQ] = useState('')
  const [open, setOpen] = useState<PolicyRow | null>(null)
  const list = useCorePolicies(at, branch)
  const registry = usePolicyRegistry()
  const catalog = useCatalog()
  const names = useMemo(() => policyNames(registry.data ?? []), [registry.data])
  const productNames = useMemo(() => new Map((catalog.data?.items ?? []).map((p) => [p.sku, p.name] as const)), [catalog.data])
  const all = useMemo(() => (list.data?.items ?? []).filter((p) => runningAt(p, at)).map((p) => policyRow(p, names)), [list.data, names, at])
  const rows = useMemo(() => searchPolicies(all, q, productNames), [all, q, productNames])

  async function exportExcel() {
    if (!rows.length) return toast.info('Không có chính sách nào để xuất.')
    try {
      await downloadXlsx(`chinh-sach-ban-hang-${at}-${fileStamp()}.xlsx`, 'Chính sách', policySheetRows(rows), [5, 18, 36, 44, 30, 9, 9, 9, 9, 13, 22, 22, 5])
    } catch {
      toast.error('Không xuất được Excel.')
    }
  }

  return (
    <PageShell
      title="Chính sách bán hàng"
      note={
        <>
          Chương trình bán do phần mềm kế toán phát hành, đang chạy ngày {at.split('-').reverse().join('/')}
          {branch ? ` ở chi nhánh ${branch}` : ''}, kênh bán tại quầy.
        </>
      }
      actions={
        <>
          <RefreshButton fetching={list.isFetching || registry.isFetching} onClick={() => void Promise.all([list.refetch(), registry.refetch()])} />
          <ExportButton onClick={() => void exportExcel()} />
        </>
      }
      filters={
        <>
          <DateInput label="Hiệu lực tại ngày" className="w-40" value={at} onChange={(v) => v && setAt(v)} />
          <Input
            type="search"
            aria-label="Tìm chính sách"
            className="w-72"
            placeholder="Mã, tên chương trình, tên / mã sản phẩm..."
            value={q}
            onChange={(e) => setQ(e.target.value)}
          />
          <Badge variant="secondary" className="ml-auto">
            {rows.length.toLocaleString('vi-VN')} chương trình
          </Badge>
        </>
      }
    >
      <PageState
        ready={!!list.data}
        error={list.error}
        errorTitle="Không đọc được chính sách từ phần mềm kế toán"
        onRetry={() => void list.refetch()}
        loadingText="Đang tải danh sách chính sách…"
        empty={rows.length === 0}
        emptyText="Không có chương trình đang chạy phù hợp."
      >
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" data-testid="policy-cards">
          {rows.map((r) => (
            <PolicyCard key={r.key} row={r} at={at} productNames={productNames} onOpen={() => setOpen(r)} />
          ))}
        </div>
      </PageState>
      <PolicyDetail row={open} at={at} productNames={productNames} onClose={() => setOpen(null)} />
    </PageShell>
  )
}

/** Một dòng điều kiện có biểu tượng (thẻ + hộp chi tiết). */
function Fact({ icon, children }: { icon: ReactNode; children: ReactNode }) {
  return (
    <li className="flex items-start gap-2">
      <span className="mt-0.5 shrink-0 text-muted-foreground [&_svg]:size-4">{icon}</span>
      <span className="min-w-0">{children}</span>
    </li>
  )
}

/** Hạn + các điều kiện ①–④; chỉ hiện dòng có giá trị (hạn và áp đồng thời / áp riêng luôn hiện). */
function Facts({ row, at }: { row: PolicyRow; at: string }) {
  const exp = expiryOf(row.to, at)
  const when = [row.timeText, row.weekdayText && `thứ ${row.weekdayText}`].filter(Boolean).join(' · ')
  return (
    <ul className="space-y-1.5 text-sm">
      <Fact icon={<CalendarClock />}>
        {exp.text}
        {exp.soon && (
          <Badge variant="destructive" className="ml-2">
            Sắp hết hạn
          </Badge>
        )}
      </Fact>
      {row.minOrder > 0 && <Fact icon={<Receipt />}>Đơn từ {formatVnd(row.minOrder)} đ</Fact>}
      {when && <Fact icon={<Clock />}>{when}</Fact>}
      {row.customerText && <Fact icon={<UserRound />}>{row.customerText}</Fact>}
      <Fact icon={<Layers />}>{row.stackable ? 'Áp đồng thời với chương trình khác' : 'Áp riêng (không cộng chương trình khác)'}</Fact>
    </ul>
  )
}

function ProductLine({ sku, name }: { sku: string; name: string }) {
  return (
    <li className="flex items-baseline justify-between gap-2">
      <span className="min-w-0 truncate">{name || sku}</span>
      {name && <span className="shrink-0 font-mono text-xs text-muted-foreground">{sku}</span>}
    </li>
  )
}

function PolicyCard({ row, at, productNames, onOpen }: { row: PolicyRow; at: string; productNames: ReadonlyMap<string, string>; onOpen: () => void }) {
  const products = policyProducts(row.skus, productNames)
  const more = products.length - CARD_PRODUCTS
  return (
    <Card
      role="button"
      tabIndex={0}
      aria-label={`Xem chi tiết ${row.name || row.policy.policyKey}`}
      className="cursor-pointer transition-shadow hover:ring-primary/50 focus-visible:ring-2 focus-visible:ring-primary"
      onClick={onOpen}
      onKeyDown={(e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault()
          onOpen()
        }
      }}
    >
      <CardHeader>
        <CardTitle className="text-lg font-semibold">{row.name || row.policy.policyKey}</CardTitle>
        <CardAction>
          <Badge>{row.kind}</Badge>
        </CardAction>
        {row.name && <CardDescription className="text-xs">{row.policy.policyKey}</CardDescription>}
      </CardHeader>
      <CardContent className="space-y-3">
        {row.description && <p className="text-base leading-snug">{row.description}</p>}
        {products.length > 0 && (
          <div>
            <ul className="space-y-0.5 text-sm">
              {products.slice(0, CARD_PRODUCTS).map((p) => (
                <ProductLine key={p.sku} {...p} />
              ))}
            </ul>
            {more > 0 && <p className="mt-0.5 text-sm font-medium text-primary">+{more} mã khác</p>}
          </div>
        )}
        <Facts row={row} at={at} />
      </CardContent>
    </Card>
  )
}

function PolicyDetail({ row, at, productNames, onClose }: { row: PolicyRow | null; at: string; productNames: ReadonlyMap<string, string>; onClose: () => void }) {
  const products = row ? policyProducts(row.skus, productNames) : []
  return (
    <Dialog open={row !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-2xl">
        {row && (
          <>
            <DialogHeader>
              <DialogTitle className="flex flex-wrap items-center gap-2">
                {row.name || row.policy.policyKey}
                <Badge>{row.kind}</Badge>
              </DialogTitle>
              <DialogDescription>
                {row.name ? `${row.policy.policyKey} · ` : ''}
                {row.from || row.to ? `${viDate(row.from) || '…'} – ${viDate(row.to) || 'không thời hạn'}` : 'Không thời hạn'}
              </DialogDescription>
            </DialogHeader>
            {row.description && <p className="text-base leading-snug">{row.description}</p>}
            {row.note && <p className="text-sm text-muted-foreground">{row.note}</p>}
            <Facts row={row} at={at} />
            <p className="text-sm text-muted-foreground">{row.scope}</p>
            {products.length > 0 && (
              <div className="space-y-1">
                <p className="text-sm font-medium">Sản phẩm áp dụng ({products.length})</p>
                <ul className="max-h-72 space-y-1 overflow-auto rounded-md border p-2 text-sm">
                  {products.map((p) => (
                    <ProductLine key={p.sku} {...p} />
                  ))}
                </ul>
              </div>
            )}
          </>
        )}
      </DialogContent>
    </Dialog>
  )
}
