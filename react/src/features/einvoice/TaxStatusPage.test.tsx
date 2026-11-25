import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { sentPortalEmails, resetWpBackofficeMock } from '@/mocks/handlers/group-b/wpBackoffice'
import { server } from '@/mocks/node'
import { pageTabs } from '@/features/sale/legacy/pageTabs'
import TaxStatusPage from './TaxStatusPage'

// Màn "Kiểm tra gửi thuế" trên REST giả tgs-pos/v1/einvoice/* (6 chứng từ đủ trạng thái).

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetWpBackofficeMock()
  pageTabs.reset()
})
afterEach(() => server.resetHandlers())

const page = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <TaxStatusPage />
    </QueryClientProvider>,
  )

describe('màn kiểm tra gửi thuế', () => {
  it('danh sách + dải tổng hợp, bấm chip lọc nhanh', async () => {
    page()
    expect(await screen.findByText('26002BT10101')).toBeTruthy()
    expect(screen.getByRole('button', { name: /2 đã gửi thành công/ })).toBeTruthy()
    expect(screen.getByRole('button', { name: /2 chưa gửi/ })).toBeTruthy()
    expect(screen.getByRole('button', { name: /2 gửi thất bại/ })).toBeTruthy()
    expect(screen.getByText('Có bill Z xử lý nội bộ: 26002BT10102Z')).toBeTruthy()
    expect(screen.getByText('Không kết nối được Viettel. Vui lòng thử lại sau hoặc báo quản lý.')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /gửi thất bại/ }))
    await waitFor(() => expect(screen.queryByText('26002BT10101')).toBeNull())
    expect(screen.getByText('26002BT10104')).toBeTruthy()
  })

  it('chi tiết hoá đơn đã xong: gửi email đa địa chỉ qua portal Viettel', async () => {
    page()
    fireEvent.click(await screen.findByText('26002BT10101'))
    expect(await screen.findByText('C26MPT00123')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /Gửi email/ }))
    fireEvent.change(await screen.findByLabelText('Email 1'), { target: { value: 'sai' } })
    fireEvent.click(screen.getAllByRole('button', { name: /Gửi email/ }).at(-1)!)
    expect(await screen.findByText('Email không hợp lệ: sai')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Email 1'), { target: { value: 'ketoan@vidu.vn' } })
    fireEvent.click(screen.getByRole('button', { name: /Thêm email/ }))
    fireEvent.change(screen.getByLabelText('Email 2'), { target: { value: 'chu@vidu.vn' } })
    fireEvent.click(screen.getAllByRole('button', { name: /Gửi email/ }).at(-1)!)
    await waitFor(() => expect(sentPortalEmails).toEqual([{ saleLedgerId: 9101, emails: ['ketoan@vidu.vn', 'chu@vidu.vn'] }]))
  })

  it('chứng từ chưa gửi: nút Gửi lại mở màn cũ thành tab của máy bán', async () => {
    page()
    fireEvent.click(await screen.findByText('26002BT10103'))
    fireEvent.click(await screen.findByRole('button', { name: /Gửi lại \(màn cũ\)/ }))
    const tabs = pageTabs.get().tabs
    expect(tabs).toHaveLength(1)
    expect(tabs[0]).toMatchObject({ label: 'Kiểm tra gửi thuế (màn cũ)', url: '/pos-viettel-tax/?compact_embed=1' })
  })
})
