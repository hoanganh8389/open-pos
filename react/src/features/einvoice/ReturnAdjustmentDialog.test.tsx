// [2026-11-28 10:30 PM Võ Hoàng] Thử lại 28/11: mở lại phiếu hoàn đã gửi lỗi → thấy ngay lỗi lần trước, nút "Gửi lại" (đóng góp)
import { render, screen } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { einvoiceThaoTac } from '@/api/einvoiceThaoTac'
import type { EinvoiceStatusRow } from '@/api/backofficeWp'
import { ReturnAdjustmentDialog } from './ReturnAdjustmentDialog'

afterEach(() => vi.restoreAllMocks())

const row = (p: Partial<EinvoiceStatusRow>): EinvoiceStatusRow => ({ row_key: 'return_adjustment:3', document_type: 'return_adjustment', invoice_state: 'pending', queue_id: 3, local_ledger_code: 'CN02.B00015', ...p })

function show(item: EinvoiceStatusRow) {
  vi.spyOn(einvoiceThaoTac, 'adjustmentPreview').mockResolvedValue({ id: 3, status: 'preview_required' })
  render(<QueryClientProvider client={new QueryClient()}><ReturnAdjustmentDialog item={item} onClose={() => {}} onDone={() => {}} /></QueryClientProvider>)
}

describe('ReturnAdjustmentDialog', () => {
  it('lần gửi trước lỗi → hiện lỗi ngay khi mở và nút Gửi lại', async () => {
    show(row({ invoice_state: 'error', error_message: 'VALIDATE_ADJUSTED_REPLACE_INVOICE' }))
    expect(screen.getByRole('alert').textContent).toContain('Lần gửi trước lỗi: VALIDATE_ADJUSTED_REPLACE_INVOICE')
    expect(await screen.findByRole('button', { name: /Gửi lại Viettel\/CQT/ })).toBeTruthy()
  })

  it('chưa gửi lần nào → không báo lỗi, nút Gửi hóa đơn điều chỉnh', async () => {
    show(row({}))
    expect(await screen.findByRole('button', { name: /Gửi hóa đơn điều chỉnh/ })).toBeTruthy()
    expect(screen.queryByRole('alert')).toBeNull()
  })
})
