// [2026-12-14 Võ Hoàng] NT-BH-106 / NT-BH-108 trên main: công tắc BH17 tắt (TGS) → khối khách như cũ: không chip nợ, không hỏi nợ,
// nút Sửa xám (sửa ở màn Khách hàng) (đóng góp)
import { render, screen } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const features = { customerEdit: false, stockOthers: false, sellOnCredit: false, onlineOrders: false, invoiceHold: false, shipCollect: false }
vi.mock('@/application/useBootstrap', () => ({ useFeatures: () => features }))
const useCustomerDebt = vi.fn()
vi.mock('@/api/hooks/debt', () => ({ useCustomerDebt: (id: string | undefined, enabled: boolean) => useCustomerDebt(id, enabled) }))
vi.mock('../legacy/LegacyCustomerSearch', () => ({ LegacyCustomerSearch: () => null }))

const { SaleCustomerBlock } = await import('./SaleCustomerBlock')
const customer = { id: 'kh-1', name: 'Chị Lan', phone: '0912345678' }
const show = () =>
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter>
        <SaleCustomerBlock customerRef={null} customer={customer} />
      </MemoryRouter>
    </QueryClientProvider>,
  )

describe('khối khách theo công tắc BH17', () => {
  beforeEach(() => {
    Object.assign(features, { customerEdit: false, sellOnCredit: false })
    useCustomerDebt.mockReset()
  })

  it('tắt hết (TGS): không hỏi nợ, không chip "Đang nợ", nút Sửa xám', () => {
    useCustomerDebt.mockReturnValue({ data: { balance: 500000 } })
    show()
    expect(useCustomerDebt).toHaveBeenCalledWith('kh-1', false)
    expect(screen.queryByText(/Đang nợ/)).toBeNull()
    for (const b of screen.getAllByRole('button', { name: 'Sửa' })) expect(b).toBeDisabled()
  })

  it('bật bán ghi nợ + sửa khách: có chip nợ, nút Sửa bấm được', () => {
    Object.assign(features, { customerEdit: true, sellOnCredit: true })
    useCustomerDebt.mockReturnValue({ data: { balance: 500000 } })
    show()
    expect(useCustomerDebt).toHaveBeenCalledWith('kh-1', true)
    expect(screen.getByText(/Đang nợ 500\.000 · Thu nợ/)).toBeInTheDocument()
    for (const b of screen.getAllByRole('button', { name: 'Sửa' })) expect(b).toBeEnabled()
  })
})
