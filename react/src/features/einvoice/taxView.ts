import type { EinvoiceReturn, EinvoiceSale, SaleInvoice } from '@/api/einvoice'

export type SaleTaxView =
  | { kind: 'loading' }
  | { kind: 'done'; invoiceNo: string }
  | { kind: 'cqt'; invoiceNo: string }
  | { kind: 'retry' }
  | { kind: 'send' }

/** Hoá đơn của phiếu bán → nút hiện ở hộp xem lại đơn. */
export function saleTaxView(sale: EinvoiceSale | undefined, loading: boolean): SaleTaxView {
  if (loading) return { kind: 'loading' }
  const inv: SaleInvoice | null | undefined = sale?.invoice
  if (!inv) return { kind: 'send' }
  if (inv.state === 'done' && inv.issued) return { kind: 'done', invoiceNo: inv.invoiceNo }
  if (inv.issued) return { kind: 'cqt', invoiceNo: inv.invoiceNo } // đã có số, chưa gửi CQT xong
  if (inv.state === 'skipped') return { kind: 'send' }
  return { kind: 'retry' }
}

export type ReturnTaxView =
  | { kind: 'loading' }
  | { kind: 'not_synced' }
  | { kind: 'no_original' }
  | { kind: 'none' }
  | { kind: 'waiting'; message: string }
  | { kind: 'not_required'; message: string }
  | { kind: 'send'; retry: boolean }
  | { kind: 'done'; invoiceNo: string }

/** Phiếu điều chỉnh của phiếu hoàn → nút hiện ở hộp xem lại phiếu hoàn. */
export function returnTaxView(r: EinvoiceReturn | undefined, loading: boolean): ReturnTaxView {
  if (loading) return { kind: 'loading' }
  if (!r || !r.mirrored) return { kind: 'not_synced' }
  const a = r.adjustment
  if (!a) return r.saleInvoice?.issued ? { kind: 'none' } : { kind: 'no_original' }
  switch (a.status) {
    case 'done':
      return { kind: 'done', invoiceNo: a.invoiceNo }
    case 'blocked':
      return { kind: 'waiting', message: a.message }
    case 'skipped':
      return { kind: 'not_required', message: a.message }
    case 'error':
      return { kind: 'send', retry: true }
    default:
      return { kind: 'send', retry: false }
  }
}
