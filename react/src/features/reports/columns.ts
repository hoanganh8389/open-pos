import type { CategorySalesRow, CollectionRow, DailySalesRow, SalesLineRow, SalesSummaryRow } from '@/api/types'
import { dateTime } from '@/shared/ui/time'
import type { GridColumn } from '@/shared/table/grid'
import { expText, lotText, viDate, type ReportKind } from './salesFacts'

// Cột các báo cáo bán hàng, đúng thứ tự / tên cột POS cũ (partials/pos-bctk-sales-report.php, pos-sales-collection-report.php…).
// NT-BH-043: số do máy chủ trả; `sumKey` = khoá tổng ở meta.sums. Cột POS cũ máy chủ chưa trả thì bỏ (ghi ở từng màn).

/** Cột Giá vốn: chỉ thêm khi máy chủ trả (người xem có pos:report — meta.cost). Tháng chưa tính giá vốn: ô ghi chú thay số. */
export const COST_COLUMN: GridColumn<SalesLineRow> = {
  key: 'cost',
  label: 'Giá vốn',
  value: (r) => (typeof r.costAmount === 'number' ? r.costAmount : (r.costNote ?? '')),
  kind: 'money',
  total: true,
}

// Báo cáo bán hàng gọn (Hoàng 02/12): bỏ Lý do, Trả lại, Shop bán gốc, Thuế, Trước thuế; chỉ MỘT cột SL + MỘT cột ĐVT theo ĐVT bán ra
// (đơn vị lúc bán — Lốc / Thùng / Hộp…; máy chủ: saleUnit = unit_name, saleQty = unit_qty), bỏ SL / ĐVT / ĐG theo ĐVT cơ bản. Đơn giá =
// giá một ĐVT bán ra. Cột SL không cộng ở chân bảng (Hoàng chốt 02/12: các dòng khác ĐVT — Lon + Thùng — cộng chung không có
// nghĩa). Cột "Trả lại" chỉ hiện khi Loại báo cáo = Tất cả (Hoàng chốt 02/12); Bán hàng / Trả hàng thì không có cột này.
const RETURNED_COLUMN: GridColumn<SalesLineRow> = { key: 'returned', label: 'Trả lại', value: (r) => r.returnText }

const BEFORE_COST: GridColumn<SalesLineRow>[] = [
  { key: 'sku', label: 'Mã hàng', value: (r) => r.sku, mono: true },
  { key: 'name', label: 'Tên hàng', value: (r) => r.name },
  { key: 'group', label: 'Nhóm', value: (r) => r.group },
  { key: 'date', label: 'Ngày', value: (r) => dateTime(r.createdAt), sortValue: (r) => Date.parse(r.createdAt) },
  { key: 'doc', label: 'Phiếu', value: (r) => r.doc, mono: true },
  RETURNED_COLUMN,
  { key: 'saleQty', label: 'SL', value: (r) => r.saleQty, kind: 'number' },
  { key: 'saleUnit', label: 'ĐVT', value: (r) => r.saleUnit },
  { key: 'unitPrice', label: 'Đơn giá', value: (r) => r.unitPrice, kind: 'money' },
  { key: 'discount', label: 'Chiết khấu', value: (r) => r.discount, kind: 'money' },
  { key: 'amount', label: 'Thành tiền', value: (r) => r.amount, kind: 'money', total: true },
  { key: 'revenue', label: 'Doanh thu', value: (r) => r.revenue, kind: 'money', total: true },
]

const AFTER_COST: GridColumn<SalesLineRow>[] = [
  { key: 'cashier', label: 'Nhân viên', value: (r) => r.cashier },
  { key: 'cashierId', label: 'Mã NV', value: (r) => r.cashierId, mono: true },
  { key: 'customer', label: 'Khách hàng', value: (r) => r.customerName },
  { key: 'phone', label: 'Điện thoại', value: (r) => r.phone, mono: true },
  { key: 'payment', label: 'Thanh toán', value: (r) => r.payment },
  { key: 'lot', label: 'Số lô', value: (r) => lotText(r.lots), mono: true },
  { key: 'exp', label: 'Hạn dùng', value: (r) => expText(r.lots) },
  { key: 'channel', label: 'Kênh', value: (r) => r.channel },
  { key: 'note', label: 'Ghi chú', value: (r) => r.note },
]

/**
 * Báo cáo bán hàng (partials/pos-bctk-sales-report.php, 'sales'); `withCost` = máy chủ có trả giá vốn; `kind` = Loại báo cáo (cột
 * Trả lại chỉ có ở 'all').
 */
export const salesColumns = (withCost: boolean, kind: ReportKind = 'all'): GridColumn<SalesLineRow>[] =>
  [...BEFORE_COST, ...(withCost ? [COST_COLUMN] : []), ...AFTER_COST].filter((c) => c !== RETURNED_COLUMN || kind === 'all')

/** Tổng hợp bán hàng (partials/pos-bctk-sales-report.php, 'sales_summary'). */
export const SUMMARY_COLUMNS: GridColumn<SalesSummaryRow>[] = [
  { key: 'doc', label: 'Phiếu bán hàng', value: (r) => r.doc, mono: true },
  { key: 'date', label: 'Ngày', value: (r) => dateTime(r.createdAt), sortValue: (r) => Date.parse(r.createdAt) },
  { key: 'reason', label: 'Lý do', value: (r) => r.reason },
  { key: 'returned', label: 'Trả lại', value: (r) => r.returnText },
  { key: 'orderBranch', label: 'Shop bán gốc', value: (r) => (r.isReturn ? (r.orderBranchCode ?? '') : ''), mono: true },
  // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: cột "Thêm quà thủ công" = đơn có quà ngoài CTKM (giftKey tay:…) — chỉ Có / trống, không giá vốn (đóng góp).
  { key: 'manualGift', label: 'Thêm quà thủ công', value: (r) => (r.manualGift ? 'Có' : '') },
  { key: 'customer', label: 'Khách hàng', value: (r) => r.customerName },
  { key: 'phone', label: 'Điện thoại', value: (r) => r.phone, mono: true },
  { key: 'cashier', label: 'Nhân viên', value: (r) => r.cashier },
  { key: 'cashierId', label: 'Mã NV', value: (r) => r.cashierId, mono: true },
  { key: 'payment', label: 'Thanh toán', value: (r) => r.payment },
  { key: 'total', label: 'Tổng tiền', value: (r) => r.total, kind: 'money', total: true },
  { key: 'revenue', label: 'Doanh thu', value: (r) => r.revenue, kind: 'money', total: true },
  { key: 'paid', label: 'Đã trả', value: (r) => r.paid, kind: 'money', total: true },
  { key: 'debt', label: 'Còn nợ', value: (r) => r.debt, kind: 'money', total: true },
  { key: 'channel', label: 'Kênh', value: (r) => r.channel },
  { key: 'note', label: 'Ghi chú', value: (r) => r.note },
]

/** Báo cáo thu tiền bán hàng (pos-sales-collection-report.php). Bỏ "Mã HTsoft" (Q4). */
export const COLLECTION_COLUMNS: GridColumn<CollectionRow>[] = [
  { key: 'receiptNo', label: 'Số phiếu thu tiền', value: (r) => r.receiptNo, mono: true },
  { key: 'receiptDate', label: 'Ngày thu tiền', value: (r) => dateTime(r.receiptDate), sortValue: (r) => Date.parse(r.receiptDate) },
  { key: 'saleCode', label: 'Số phiếu bán hàng', value: (r) => r.saleCode, mono: true },
  { key: 'saleDate', label: 'Ngày phiếu bán hàng', value: (r) => dateTime(r.saleDate), sortValue: (r) => Date.parse(r.saleDate) },
  { key: 'saleTotal', label: 'Tổng tiền', value: (r) => r.saleTotal, kind: 'money', total: true, sumKey: 'paid' },
  { key: 'paid', label: 'Số tiền đã thanh toán', value: (r) => r.paid, kind: 'money', total: true },
  { key: 'customerCode', label: 'Mã khách hàng', value: (r) => r.customerCode, mono: true },
  { key: 'customerName', label: 'Tên khách hàng', value: (r) => r.customerName },
  { key: 'branch', label: 'Chi nhánh', value: (r) => r.branch },
  { key: 'bank', label: 'Ngân hàng', value: (r) => r.bank },
  { key: 'payment', label: 'Hình thức TT', value: (r) => r.payment },
  { key: 'saleBranch', label: 'Mã CN phiếu bán', value: (r) => r.branch },
  { key: 'reason', label: 'Lý do thu', value: (r) => r.reason },
  { key: 'note', label: 'Ghi chú phiếu thu', value: (r) => r.note },
  { key: 'type', label: 'Loại phiếu', value: (r) => r.type },
  { key: 'createdBy', label: 'User tạo PTT', value: (r) => r.createdBy },
]

/** Bán hàng theo danh mục (pos-category-sales-report.php). Nhóm = đường cây "Sữa / Sữa bột". */
export const CATEGORY_COLUMNS: GridColumn<CategorySalesRow>[] = [
  { key: 'sku', label: 'Mã hàng', value: (r) => r.sku, mono: true },
  { key: 'name', label: 'Tên hàng', value: (r) => r.name },
  { key: 'group', label: 'Nhóm', value: (r) => r.group },
  { key: 'qty', label: 'Số lượng', value: (r) => r.qty, kind: 'number', total: true },
  { key: 'revenue', label: 'Doanh thu', value: (r) => r.revenue, kind: 'money', total: true },
]

/** Doanh số theo ngày (pos-daily-sales-report.php). */
export const DAILY_COLUMNS: GridColumn<DailySalesRow>[] = [
  { key: 'date', label: 'Ngày', value: (r) => viDate(r.date), sortValue: (r) => r.date },
  { key: 'qty', label: 'Số lượng', value: (r) => r.qty, kind: 'number', total: true },
  { key: 'revenue', label: 'Doanh thu', value: (r) => r.revenue, kind: 'money', total: true },
  { key: 'ratio', label: 'Tỉ trọng', value: (r) => r.ratio, kind: 'percent', footer: (rows) => (rows.some((r) => r.revenue) ? '100,00%' : '0%') },
]
