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
export type Bootstrap = S['Bootstrap']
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
export type StockLevel = S['StockLevel']

// Khách hàng
export type Customer = S['Customer']
export type CustomerDraft = S['CustomerDraft']
export type OrderCustomer = S['OrderCustomer']

// Đơn bán
export type ManualDiscount = S['ManualDiscount']
export type OrderLineDraft = S['OrderLineDraft']
export type PaymentDraft = S['PaymentDraft']
export type OrderDraft = S['OrderDraft']
export type OrderLine = S['OrderLine']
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
export type ShiftSummary = S['ShiftSummary']
export type ShiftCloseDraft = S['ShiftCloseDraft']
export type ShiftReport = S['ShiftReport']
export type Dashboard = S['Dashboard']
export type MethodAmount = S['MethodAmount']

// [2026-11-25 Võ Hoàng] Màn React thay trang phụ: chính sách (Core), Sổ CSKH, nhật ký, cài đặt, giao diện, đào tạo (REST tgs-pos/v1 của website)
export type CorePolicy = S['CorePolicy']
export type CorePolicyList = S['CorePolicyList']
export type CskhRow = S['CskhRow']
export type CskhReport = S['CskhReport']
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
