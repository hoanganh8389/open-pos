// [2026-12-09 Võ Hoàng] Ớt Chuông (chốt 09/12 mục 3, 8): tooltip tồn ⓘ, lý do bấm nhanh (đóng góp)
import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { StockHint } from '@/features/stock/StockHint'
import { ReasonDialog } from './ReasonDialog'

describe('Ớt Chuông — giao diện máy bán 09/12', () => {
  it('ⓘ: rê chuột hiện tồn shop này (ĐVT của dòng, kèm số hoá đơn khác giữ); rời chuột thì ẩn', () => {
    render(<StockHint sku="TOM1" baseUnit="Con" canSell={3} lineUnit="Kg" held={2} over={false} others={false} />)
    const icon = screen.getByRole('button', { name: 'Tồn kho TOM1' })
    expect(screen.queryByRole('tooltip')).toBeNull()
    fireEvent.mouseEnter(icon)
    expect(screen.getByRole('tooltip')).toHaveTextContent('Tồn tại shop3 Kg (hoá đơn khác giữ 2 Con)')
    fireEvent.mouseLeave(icon)
    expect(screen.queryByRole('tooltip')).toBeNull()
  })

  it('lý do bấm nhanh: bấm "Hàng sắp hỏng" là lưu luôn, không cần gõ', () => {
    const onConfirm = vi.fn()
    render(<ReasonDialog open title="Giảm tay: Tôm" onConfirm={onConfirm} onCancel={() => {}} />)
    fireEvent.click(screen.getByRole('button', { name: 'Hàng sắp hỏng' }))
    expect(onConfirm).toHaveBeenCalledWith('Hàng sắp hỏng')
  })
})
