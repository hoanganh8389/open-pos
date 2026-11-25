import type { GridColumn } from './grid'
import type { CategoryRow, CollectionRow, DailyRow, LineRow, SummaryRow } from './salesFacts'

// Cột các báo cáo bán hàng, đúng thứ tự / tên cột POS cũ. Cột POS cũ chưa có số liệu ở module pos kế toán thì bỏ (ghi ở từng màn).

/** Báo cáo bán hàng (partials/pos-bctk-sales-report.php, 'sales'). */
export const SALES_COLUMNS: GridColumn<LineRow>[] = [
  { key: 'sku', label: 'Mã hàng', value: (r) => r.sku, mono: true },
  { key: 'name', label: 'Tên hàng', value: (r) => r.name },
  { key: 'group', label: 'Nhóm', value: (r) => r.group },
  { key: 'date', label: 'Ngày', value: (r) => r.date },
  { key: 'doc', label: 'Phiếu', value: (r) => r.doc, mono: true },
  { key: 'reason', label: 'Lý do', value: (r) => r.reason },
  { key: 'returned', label: 'Trả lại', value: (r) => r.returnText },
  { key: 'baseQty', label: 'SL ĐVT CB', value: (r) => r.baseQty, kind: 'number', total: true },
  { key: 'baseUnit', label: 'ĐVT CB', value: (r) => r.baseUnit },
  { key: 'basePrice', label: 'ĐG CB', value: (r) => r.basePrice, kind: 'money' },
  { key: 'unitPrice', label: 'ĐG MR', value: (r) => r.unitPrice, kind: 'money' },
  { key: 'discount', label: 'Chiết khấu', value: (r) => r.discount, kind: 'money' },
  { key: 'amount', label: 'Thành tiền', value: (r) => r.amount, kind: 'money', total: true },
  { key: 'revenue', label: 'Doanh thu', value: (r) => r.revenue, kind: 'money', total: true },
  { key: 'tax', label: 'Thuế', value: (r) => r.tax, kind: 'money', total: true },
  { key: 'beforeTax', label: 'Trước thuế', value: (r) => r.beforeTax, kind: 'money', total: true },
  { key: 'customer', label: 'Khách hàng', value: (r) => r.customerName },
  { key: 'phone', label: 'Điện thoại', value: (r) => r.phone, mono: true },
  { key: 'saleUnit', label: 'ĐVT MR', value: (r) => r.saleUnit },
  { key: 'saleQty', label: 'SL ĐVT MR', value: (r) => r.saleQty, kind: 'number' },
  { key: 'payment', label: 'Thanh toán', value: (r) => r.payment },
  { key: 'channel', label: 'Kênh', value: (r) => r.channel },
  { key: 'note', label: 'Ghi chú', value: (r) => r.note },
]

/** Tổng hợp bán hàng (partials/pos-bctk-sales-report.php, 'sales_summary'). */
export const SUMMARY_COLUMNS: GridColumn<SummaryRow>[] = [
  { key: 'doc', label: 'Phiếu bán hàng', value: (r) => r.doc, mono: true },
  { key: 'date', label: 'Ngày', value: (r) => r.date },
  { key: 'reason', label: 'Lý do', value: (r) => r.reason },
  { key: 'returned', label: 'Trả lại', value: (r) => r.returnText },
  { key: 'customer', label: 'Khách hàng', value: (r) => r.customerName },
  { key: 'phone', label: 'Điện thoại', value: (r) => r.phone, mono: true },
  { key: 'payment', label: 'Thanh toán', value: (r) => r.payment },
  { key: 'total', label: 'Tổng tiền', value: (r) => r.total, kind: 'money', total: true },
  { key: 'revenue', label: 'Doanh thu', value: (r) => r.revenue, kind: 'money', total: true },
  { key: 'paid', label: 'Đã trả', value: (r) => r.paid, kind: 'money', total: true },
  { key: 'debt', label: 'Còn nợ', value: (r) => r.debt, kind: 'money', total: true },
  { key: 'channel', label: 'Kênh', value: (r) => r.channel },
]

/** Báo cáo thu tiền bán hàng (pos-sales-collection-report.php). */
export const COLLECTION_COLUMNS: GridColumn<CollectionRow>[] = [
  { key: 'receiptDate', label: 'Ngày thu tiền', value: (r) => r.receiptDate },
  { key: 'saleCode', label: 'Số phiếu bán hàng', value: (r) => r.saleCode, mono: true },
  { key: 'saleDate', label: 'Ngày phiếu bán hàng', value: (r) => r.saleDate },
  { key: 'saleTotal', label: 'Tổng tiền', value: (r) => r.saleTotal, kind: 'money', total: true },
  { key: 'paid', label: 'Số tiền đã thanh toán', value: (r) => r.paid, kind: 'money', total: true },
  { key: 'customerCode', label: 'Mã khách hàng', value: (r) => r.customerCode, mono: true },
  { key: 'customerName', label: 'Tên khách hàng', value: (r) => r.customerName },
  { key: 'branch', label: 'Chi nhánh', value: (r) => r.branch },
  { key: 'payment', label: 'Hình thức TT', value: (r) => r.payment },
  { key: 'saleBranch', label: 'Mã CN phiếu bán', value: (r) => r.branch },
  { key: 'reason', label: 'Lý do thu', value: (r) => r.reason },
  { key: 'note', label: 'Ghi chú phiếu thu', value: (r) => r.note },
  { key: 'type', label: 'Loại phiếu', value: (r) => r.type },
]

/** Bán hàng theo danh mục (pos-category-sales-report.php). */
export const CATEGORY_COLUMNS: GridColumn<CategoryRow>[] = [
  { key: 'sku', label: 'Mã hàng', value: (r) => r.sku, mono: true },
  { key: 'name', label: 'Tên hàng', value: (r) => r.name },
  { key: 'group', label: 'Nhóm', value: (r) => r.group },
  { key: 'qty', label: 'Số lượng', value: (r) => r.qty, kind: 'number', total: true },
  { key: 'revenue', label: 'Doanh thu', value: (r) => r.revenue, kind: 'money', total: true },
]

/** Doanh số theo ngày (pos-daily-sales-report.php). */
export const DAILY_COLUMNS: GridColumn<DailyRow>[] = [
  { key: 'date', label: 'Ngày', value: (r) => r.date },
  { key: 'qty', label: 'Số lượng', value: (r) => r.qty, kind: 'number', total: true },
  { key: 'revenue', label: 'Doanh thu', value: (r) => r.revenue, kind: 'money', total: true },
  { key: 'ratio', label: 'Tỉ trọng', value: (r) => r.ratio, kind: 'percent', footer: (rows) => (rows.some((r) => r.revenue) ? '100,00%' : '0%') },
]
