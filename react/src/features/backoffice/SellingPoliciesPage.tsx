// [2026-11-25 Võ Hoàng] Màn Chính sách bán hàng (thay pos-selling-policies.php): chương trình đang hiệu lực từ Core kế toán (đóng góp)
import { useMemo, useState, type ReactNode } from 'react'
import { CalendarClock, Clock, Layers, Receipt, UserRound } from 'lucide-react'
import { formatVnd } from '@tgs/pos-core'
import { useCorePolicies, usePolicyRegistry } from '@/api/hooks/wpPages'
import { useSession } from '@/api/session'
import { Badge } from '@/components/ui/badge'
import { Card, CardAction, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { useClockSkew } from '@/core/clockSkew'
import { useCatalog } from '@/features/catalog/useCatalog'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { PageShell } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { expiryOf, policyNames, policyRow, policySheetRows, policyView, runningAt, searchPolicies, viDate, type PolicyRow, type ViewCombo, type ViewItem } from './policyRows'

// Như trang cũ: ô tìm (mã, nội dung, SKU, chi nhánh…), số chương trình, bấm xem chi tiết, Xuất Excel.
// Khác: nguồn là Core kế toán (bản đang hiệu lực tại ngày chọn, chi nhánh của máy, kênh POS).
// [2026-12-03 Võ Hoàng] Chốt 03/12: Tên chương trình + Mô tả (BH18); chỉ hiện chương trình đang chạy tại ngày chọn (đóng góp)
// [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 2 (2a-A, 2b ①②③④): thay bảng bằng lưới thẻ cho thu ngân đọc + tư vấn — tên
// chương trình, nhãn loại, một câu nội dung, sản phẩm (tên + mã, tối đa 3), hạn còn N ngày / Sắp hết hạn, đơn từ, khung giờ / thứ, điều
// kiện khách, áp đồng thời / áp riêng. Bỏ khỏi giao diện JSON tham số, băm nội dung, khuôn luật, số bản (Excel giữ đủ cột). Bấm thẻ →
// hộp chi tiết gọn: đủ sản phẩm + điều kiện. Tên sản phẩm lấy từ danh mục lưu trên máy bán; tìm được theo tên sản phẩm (đóng góp)

// [2026-12-24 10:02 AM Võ Hoàng] Góp ý 24/12 (đóng góp): bỏ dòng chú thích "Chương trình bán do phần mềm kế toán phát hành…"; bỏ bộ lọc ngày
// — luôn là chương trình ĐANG CHẠY HÔM NAY (giờ máy chủ = giờ máy + độ lệch đo được; chưa đo thì giờ máy), chương trình hết hạn không bao
// giờ hiện (trước lọc ngày cũ còn thấy CT hết hạn kèm nhãn "Sắp hết hạn" dễ hiểu nhầm). Thẻ hiện theo loại (bảng giảm giá / combo mua
// tặng / mức theo đơn / tóm tắt + sản phẩm), tên sản phẩm trước, mã nhỏ mờ; phần nội dung cao tối đa ~5 dòng, cuộn dọc.

/** Ngày hôm nay theo giờ máy chủ kế toán: giờ máy bán + độ lệch đo được (chưa đo = giờ máy). */
const serverToday = (skewMs: number | null) => localBusinessDate(new Date(Date.now() + (skewMs ?? 0)))

/** Hôm nay theo giờ máy chủ kế toán; tính lại khi đo được độ lệch mới. */
function useToday(): string {
  const skew = useClockSkew((s) => s.skewMs)
  return serverToday(skew)
}

type Names = ReadonlyMap<string, string>

export default function SellingPoliciesPage() {
  const branch = useSession((s) => s.branchCode)
  const at = useToday()
  const [q, setQ] = useState('')
  const [open, setOpen] = useState<PolicyRow | null>(null)
  const list = useCorePolicies(at, branch)
  const registry = usePolicyRegistry()
  const catalog = useCatalog()
  const names = useMemo(() => policyNames(registry.data ?? []), [registry.data])
  const productNames = useMemo(() => new Map((catalog.data?.items ?? []).map((p) => [p.sku, p.name] as const)), [catalog.data])
  const all = useMemo(() => (list.data?.items ?? []).filter((p) => runningAt(p, at)).map((p) => policyRow(p, names)), [list.data, names, at])
  const rows = useMemo(() => searchPolicies(all, q, productNames), [all, q, productNames])

  // Xuất Excel qua ExcelExportButton: khoá bấm lặp trong lúc tạo tệp, báo khi không có dòng, báo lỗi chung khi hỏng.
  async function exportExcel() {
    await downloadXlsx(`chinh-sach-ban-hang-${at}-${fileStamp()}.xlsx`, 'Chính sách', policySheetRows(rows), [5, 18, 36, 44, 30, 9, 9, 9, 9, 13, 22, 22, 5])
  }

  return (
    <PageShell
      title="Chính sách bán hàng"
      actions={
        <>
          <RefreshButton fetching={list.isFetching || registry.isFetching} onClick={() => void Promise.all([list.refetch(), registry.refetch()])} />
          <ExcelExportButton hasRows={rows.length > 0} emptyMessage="Không có chính sách nào để xuất." download={exportExcel} />
        </>
      }
      filters={
        <>
          <Input
            type="search"
            aria-label="Tìm chính sách"
            className="w-72"
            placeholder="Mã, tên chương trình, tên / mã sản phẩm..."
            value={q}
            onChange={(e) => setQ(e.target.value)}
          />
          <Badge variant="secondary" className="ml-auto">
            {rows.length.toLocaleString('vi-VN')} chương trình đang chạy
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
        {exp.soon && runningAt(row.policy, at) && (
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

/** Tên sản phẩm (danh mục máy bán) trước, mã nhỏ mờ; không có trong danh mục thì hiện mã. */
function ProductName({ sku, names }: { sku: string; names: Names }) {
  const name = names.get(sku)
  return (
    <span className="min-w-0">
      <span className="break-words">{name || sku}</span>
      {name && <span className="ml-1.5 font-mono text-xs text-muted-foreground">{sku}</span>}
    </span>
  )
}

/** "2 × Sữa A" (thiếu số lượng thì chỉ tên). */
function Item({ item, names }: { item: ViewItem; names: Names }) {
  return (
    <span>
      {/* [2026-12-24 05:20 PM Võ Hoàng] NGHIEM-THU — NT-BH-144: số lượng kèm ĐVT của thành phần bộ (0,5 Kg) (đóng góp) */}
      {item.qty !== null && <span className="font-semibold">{String(item.qty).replace('.', ',')}{item.unit ? ` ${item.unit}` : ''} × </span>}
      <ProductName sku={item.sku} names={names} />
    </span>
  )
}

function Items({ items, names, sep }: { items: ViewItem[]; names: Names; sep: string }) {
  return (
    <>
      {items.map((i, n) => (
        <span key={`${i.sku}-${n}`}>
          {n > 0 && <span className="text-muted-foreground">{sep}</span>}
          <Item item={i} names={names} />
        </span>
      ))}
    </>
  )
}

/** Một combo: "Mua 2 × A → Tặng 1 × B" / "Tặng chọn 1 trong: …" / "Mua 1 × A + 1 × B → Giá combo 450.000". */
function ComboLine({ combo, names }: { combo: ViewCombo; names: Names }) {
  return (
    <li className="rounded-md bg-muted/50 px-2 py-1.5 leading-snug" data-testid="policy-combo">
      <span className="font-medium text-primary">Mua </span>
      {combo.buyAny !== null && (
        <span>
          {combo.buyAny} sản phẩm bất kỳ{combo.buy.length ? ' trong: ' : ''}
        </span>
      )}
      <Items items={combo.buy} names={names} sep={combo.buyAny !== null ? ' / ' : ' + '} />
      <span className="px-1 text-muted-foreground">→</span>
      {combo.reward ? (
        <span className="font-medium">{combo.reward}</span>
      ) : (
        <>
          <span className="font-medium text-primary">Tặng </span>
          {combo.choose > 0 && <span>chọn {combo.choose} trong: </span>}
          <Items items={combo.get} names={names} sep={combo.choose > 0 ? ' / ' : ' + '} />
        </>
      )}
    </li>
  )
}

/** Nội dung theo loại: tóm tắt, bảng Sản phẩm | Mức giảm, combo mua tặng, mức theo đơn. `compact`: trên thẻ (cao tối đa ~5 dòng, cuộn). */
function PolicyBody({ row, names, compact }: { row: PolicyRow; names: Names; compact?: boolean }) {
  const view = useMemo(() => policyView(row.policy.ruleContract, row.policy.params), [row.policy])
  if (row.policy.problem) return <p className="text-sm text-destructive">{row.description}</p>
  const box = compact ? 'max-h-44 overflow-y-auto' : 'max-h-[55vh] overflow-y-auto'
  const withValue = view.products.some((p) => p.value)
  return (
    <div className="space-y-2">
      {view.headline && <p className="text-sm font-semibold" data-testid="policy-headline">{view.headline}</p>}
      {view.summary.map((s) => (
        <p key={s} className="text-sm leading-snug">
          {s}
        </p>
      ))}
      {view.steps.length > 0 && (
        <ul className={`space-y-1 text-sm ${box}`} data-testid="policy-steps">
          {view.steps.map((st, i) => (
            <li key={i} className="rounded-md bg-muted/50 px-2 py-1.5 leading-snug">
              <span className="font-medium">{st.when}</span>
              <span className="px-1 text-muted-foreground">→</span>
              {st.then}
              {st.gifts.length > 0 && (
                <>
                  <span className="font-medium text-primary">tặng </span>
                  <Items items={st.gifts} names={names} sep=" + " />
                </>
              )}
            </li>
          ))}
        </ul>
      )}
      {view.combos.length > 0 && (
        <ul className={`space-y-1 text-sm ${box}`} data-testid="policy-combos">
          {view.combos.map((c, i) => (
            <ComboLine key={i} combo={c} names={names} />
          ))}
        </ul>
      )}
      {view.products.length > 0 && (
        <div className={`rounded-md border ${box}`} data-testid="policy-products">
          <Table>
            {withValue && (
              <TableHeader className="sticky top-0 bg-background">
                <TableRow>
                  <TableHead className="h-8">Sản phẩm</TableHead>
                  <TableHead className="h-8 text-right">Mức giảm</TableHead>
                </TableRow>
              </TableHeader>
            )}
            <TableBody>
              {view.products.map((p) => (
                <TableRow key={p.sku}>
                  <TableCell className="py-1.5 whitespace-normal">
                    <ProductName sku={p.sku} names={names} />
                  </TableCell>
                  {withValue && <TableCell className="py-1.5 text-right font-medium whitespace-normal">{p.value}</TableCell>}
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
    </div>
  )
}

function PolicyCard({ row, at, productNames, onOpen }: { row: PolicyRow; at: string; productNames: Names; onOpen: () => void }) {
  return (
    <Card
      role="button"
      tabIndex={0}
      aria-label={`Xem chi tiết ${row.name || row.policy.policyKey}`}
      className="h-full cursor-pointer transition-shadow hover:ring-primary/50 focus-visible:ring-2 focus-visible:ring-primary"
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
      <CardContent className="flex flex-1 flex-col gap-3">
        <div className="flex-1">
          <PolicyBody row={row} names={productNames} compact />
        </div>
        <Facts row={row} at={at} />
      </CardContent>
    </Card>
  )
}

function PolicyDetail({ row, at, productNames, onClose }: { row: PolicyRow | null; at: string; productNames: Names; onClose: () => void }) {
  return (
    <Dialog open={row !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent restoreFocus className="sm:max-w-2xl">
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
            {row.note && <p className="text-sm text-muted-foreground">{row.note}</p>}
            <PolicyBody row={row} names={productNames} />
            <Facts row={row} at={at} />
            <p className="text-sm text-muted-foreground">{row.scope}</p>
          </>
        )}
      </DialogContent>
    </Dialog>
  )
}
