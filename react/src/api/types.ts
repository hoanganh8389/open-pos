// Kiểu dữ liệu của hợp đồng API, lấy từ src/api/schema.d.ts (sinh từ openapi/pos.yaml bằng `npm run gen:api`).
// Muốn đổi kiểu: sửa openapi/pos.yaml rồi sinh lại, không sửa tay ở đây.
import type { ApiErrorBody } from '@tgs/pos-core'
import type { components } from './schema'

type S = components['schemas']

export type PageMeta = { page: number; pageSize: number; total: number; sums?: Record<string, number> }
export type ApiEnvelope<T> = { ok: true; data: T; meta?: PageMeta } | { ok: false; error: ApiErrorBody }

// Phiên, khởi động
export type SessionUser = S['SessionUser']
export type BranchRef = S['BranchRef']
export type AuthTokens = S['AuthTokens']
export type CodeName = S['CodeName']
export type PaymentMethod = S['PaymentMethod']
// [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 4: serverNow = giờ máy chủ kế toán lúc trả lời (ISO 8601) để đo lệch giờ; máy chủ cũ không gửi (đóng góp)
export type Bootstrap = S['Bootstrap'] & { serverNow?: string }
export type SequenceReservation = S['SequenceReservation']

// Danh mục, tồn Ⓐ
export type Product = S['Product']
export type ProductUnit = S['SaleUnit']
export type PromotionCatalog = S['PromotionCatalog']
export type LoyaltyProgramDto = S['LoyaltyProgram']
export type CustomerLoyalty = S['CustomerLoyalty']
export type OrderLoyalty = S['OrderLoyalty']
export type LoyaltyVoucherDto = S['LoyaltyVoucher']
export type PromotionPolicy = S['PromotionPolicy']
export type PromotionSelection = S['PromotionSelection']
export type CatalogSnapshot = S['CatalogSnapshot']
// NT-BH-122: available = tồn có hoá đơn (bán được cho dòng hàng bán); total = tồn tổng; z = phần không hoá đơn. Máy chủ cũ không trả total / z.
export type StockLevel = S['StockLevel'] & { total?: number; z?: number }

// Khách hàng
export type Customer = S['Customer']
export type CustomerDraft = S['CustomerDraft']
export type OrderCustomer = S['OrderCustomer']

// Đơn bán
export type ManualDiscount = S['ManualDiscount']
// [2026-12-12 Võ Hoàng] NT-BH-121: `zBill` — dòng quà tách sang bill Z (module pos nhận từ 11/12, tài liệu 54); hợp đồng sinh chưa có trường này (đóng góp)
export type OrderLineDraft = S['OrderLineDraft'] & { zBill?: boolean }
export type PaymentDraft = S['PaymentDraft']
export type OrderDraft = S['OrderDraft']
export type OrderLine = S['OrderLine']
/** NT-BH-144: bộ combo giá cố định của dòng (in bill "Combo <tên> × n"). */
export type LineCombo = S['LineCombo']
export type Order = S['Order']
export type OrderStatus = Order['status']
export type CreateOrderResult = S['CreateOrderResult']
export type OrderPromotion = S['OrderPromotion']
export type ZBill = S['ZBill']
export type OrderQr = S['OrderQr']
export type PolicyRefDto = S['PolicyRef']
export type PolicyFindingDto = S['PolicyFinding']
export type InvoiceBuyer = S['InvoiceBuyer']
export type OrderBranch = S['OrderBranch']
export type ReturnApproval = S['ReturnApproval']
export type QrManualConfirm = S['QrManualConfirm']
export type QrNotify = S['QrNotify']

// Hoàn hàng
export type Returnable = S['Returnable']
export type ReturnableLine = S['ReturnableLine']
export type ReturnDraft = S['ReturnDraft']
export type ReturnOrder = S['ReturnOrder']
// NT-BH-030: yêu cầu trả quá hạn (thay ô gõ tên người duyệt)
export type ReturnApprovalDraft = S['ReturnApprovalDraft']
export type ReturnApprovalRequest = S['ReturnApprovalRequest']

// Ca bán, báo cáo
export type ShiftRef = S['ShiftRef']
// [2026-12-14 09:55 AM Võ Hoàng] NT-BH-123: két phải có trừ tiền mặt mang đi bằng phiếu chuyển tiền trong ca (kế toán trả thêm; bản cũ không có) (đóng góp)
type ShiftTransfers = { cashTransferOut?: number; cashTransferIn?: number; cashTransfers?: { docNo: string; amount: number }[] }
// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: phiếu tồn đọng (warnings, không chặn) + đếm tiền theo mệnh giá gửi kèm khi chốt; kế toán bản cũ không có / bỏ qua (đóng góp)
/** Việc chuyển ca sau (không chặn chốt): einvoice_waiting, transfer_receive_pending, online_open, held_tabs… — hiện bằng `message`. */
export type ShiftWarning = { kind: string; count: number; message: string }
/** Một dòng đếm két: mệnh giá × số tờ. */
export type CashCountLine = { denom: number; qty: number }
type ShiftCashCount = { cashCount?: CashCountLine[]; cashOther?: number }
export type ShiftSummary = S['ShiftSummary'] & ShiftTransfers & { warnings?: ShiftWarning[] }
export type ShiftCloseDraft = S['ShiftCloseDraft'] & ShiftCashCount
export type ShiftReport = S['ShiftReport'] & ShiftTransfers & { warnings?: ShiftWarning[] } & ShiftCashCount
export type Dashboard = S['Dashboard']
export type MethodAmount = S['MethodAmount']

// [2026-11-25 Võ Hoàng] Màn React thay trang phụ: chính sách (Core), Sổ CSKH, nhật ký, cài đặt, giao diện, đào tạo (REST tgs-pos/v1 của website)
export type CorePolicy = S['CorePolicy']
export type CorePolicyList = S['CorePolicyList']
export type CskhRow = S['CskhRow']
export type CskhReport = S['CskhReport']
// [2026-12-07 05:30 PM Võ Hoàng] phiếu BH10 kế toán lập trên màn Đơn hàng (đóng góp)
export type WpKetoanOrder = S['WpKetoanOrder']
export type ActivityShop = S['ActivityShop']
export type ActivityDay = S['ActivityDay']
export type ActivityHour = S['ActivityHour']
export type ActivityEntry = S['ActivityEntry']
export type ActivityLogReport = S['ActivityLogReport']
export type StoreSettings = S['StoreSettings']
export type StoreSettingsDraft = S['StoreSettingsDraft']
export type ShopTheme = S['ShopTheme']
export type ShopThemeList = S['ShopThemeList']
export type ShopThemeSaved = S['ShopThemeSaved']
export type TrainingItem = S['TrainingItem']
export type TrainingLesson = S['TrainingLesson']
export type TrainingList = S['TrainingList']

// [2026-11-26 Võ Hoàng] NGHIEM-THU — NT-BH-043: 5 báo cáo bán hàng gom ở máy chủ (module pos: /pos/reports/sales-lines, sales-summary,
// collections, by-category, daily). Khuôn theo modules/pos/api/sales-report.ts của kế toán; chưa có trong openapi/pos.yaml nên khai tay.

/** Nhóm hàng (khung nhìn bizcity_read.item_groups) — cây qua `parentCode`. */
export type ItemGroup = { code: string; name: string; fullName: string; parentCode: string | null; isActive: boolean }

/** Lô đã xuất của dòng (khung nhìn bizcity_read.document_lots). */
export type ReportLot = { lotNo: string; expDate: string | null; qty: number }

/** Báo cáo bán hàng: một dòng một mặt hàng của phiếu bán (XBA) / phiếu trả (NTH1). */
export type SalesLineRow = {
  key: string
  orderId: string
  returnId?: string
  sku: string
  name: string
  groupCode: string
  groupName: string
  /** Đường nhóm từ gốc: "Sữa / Sữa bột". */
  group: string
  businessDate: string
  createdAt: string
  doc: string
  reason: string
  isReturn: boolean
  returnText: string
  /** NT-BH-070: shop bán của đơn gốc (dòng trả hàng mua ở shop khác). */
  orderBranchCode?: string
  baseQty: number
  baseUnit: string
  basePrice: number
  unitPrice: number
  discount: number
  amount: number
  /** Dòng trả ghi âm. */
  revenue: number
  tax: number
  beforeTax: number
  customerName: string
  phone: string
  saleUnit: string
  saleQty: number
  payment: string
  channel: string
  note: string
  /** Thu ngân lập phiếu (phiếu cũ trước khi module ghi tên thì trống). */
  cashier: string
  /** Định danh người lập phiếu (Mã NV). */
  cashierId: string
  lots: ReportLot[]
  /** Chỉ có khi người xem có quyền pos:report. */
  unitCost?: number | null
  costAmount?: number | null
  costStatus?: 'ok' | 'not_run' | 'no_cost'
  costNote?: string
}

/** Tổng hợp bán hàng: một dòng một phiếu. */
export type SalesSummaryRow = {
  key: string
  orderId: string
  returnId?: string
  doc: string
  businessDate: string
  createdAt: string
  reason: string
  isReturn: boolean
  returnText: string
  /** NT-BH-070: shop bán của đơn gốc (phiếu trả hàng mua ở shop khác). */
  orderBranchCode?: string
  customerName: string
  phone: string
  cashier: string
  cashierId: string
  payment: string
  total: number
  revenue: number
  paid: number
  debt: number
  channel: string
  /** Ghi chú phiếu (phiếu trả: lý do trả). */
  note: string
  /** Có dòng quà thêm tay (không theo chương trình). */
  manualGift: boolean
}

/** Thu tiền bán hàng: một dòng một khoản thu như bút toán thu tiền của sổ. */
export type CollectionRow = {
  key: string
  orderId: string
  /** Mã tham chiếu thanh toán, không có thì số đơn (như sổ). */
  receiptNo: string
  receiptDate: string
  saleCode: string
  saleDate: string
  businessDate: string
  saleTotal: number
  paid: number
  customerCode: string
  customerName: string
  branch: string
  method: string
  payment: string
  /** Tài khoản ngân hàng khai ở hình thức thanh toán. */
  bank: string
  paymentRef?: string
  reason: string
  note: string
  type: string
  /** Người thu = thu ngân lập đơn. */
  createdBy: string
  createdById: string
}

/** Bán hàng theo danh mục: gom theo mã hàng. */
export type CategorySalesRow = { key: string; sku: string; name: string; groupCode: string; groupName: string; group: string; qty: number; revenue: number }

/** Doanh số theo ngày: mỗi ngày một dòng (`date` yyyy-mm-dd; `key` = `date`, máy bán gắn khi nhận). */
export type DailySalesRow = { key: string; date: string; qty: number; revenue: number; ratio: number }

/** meta của các báo cáo: tổng của CẢ khoảng lọc (không chỉ trang đang xem). */
export type ReportMeta = {
  page?: number
  pageSize?: number
  total?: number
  sums?: Record<string, unknown>
  /** Có trả cột giá vốn (người xem có pos:report). */
  cost?: boolean
  branch?: string
  /** Cây nhóm hàng cho bộ chọn (by-category). */
  groups?: ItemGroup[]
  from?: string
  to?: string
}
