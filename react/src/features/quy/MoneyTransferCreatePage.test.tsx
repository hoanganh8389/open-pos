import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { expect, it, vi } from 'vitest'
import MoneyTransferCreatePage from './MoneyTransferCreatePage'

vi.mock('./TransferForm', () => ({
  TransferForm: ({ editId }: { editId: string | number }) => <div data-testid="cash-transfer-edit-id">{editId}</div>,
}))

const open = (query: string) => render(
  <MemoryRouter initialEntries={['/money-transfer-create' + query]}><MoneyTransferCreatePage /></MemoryRouter>,
)

it.each(['11', '4e2ea75f-f614-4a24-a476-d9705330d391'])('opens the requested legacy cash transfer %s', (id) => {
  open('?edit_ct_id=' + id)
  expect(screen.getByRole('heading', { name: 'Sửa phiếu chuyển tiền' })).toBeInTheDocument()
  expect(screen.getByTestId('cash-transfer-edit-id')).toHaveTextContent(id)
})

it('rejects an invalid edit link before showing the transfer form', () => {
  open('?edit_ct_id=11.9')
  expect(screen.getByRole('alert')).toHaveTextContent('Mã phiếu chuyển tiền không hợp lệ.')
  expect(screen.queryByTestId('cash-transfer-edit-id')).toBeNull()
})

it('opens a blank form when no edit ID is specified', () => {
  open('')
  expect(screen.getByRole('heading', { name: 'Tạo phiếu chuyển tiền' })).toBeInTheDocument()
  expect(screen.getByTestId('cash-transfer-edit-id')).toHaveTextContent('0')
})
