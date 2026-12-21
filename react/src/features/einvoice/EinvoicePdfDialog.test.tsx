import { render, screen } from '@testing-library/react'
import { afterEach, expect, it, vi } from 'vitest'
import { EinvoicePdfDialog } from './EinvoicePdfDialog'

afterEach(() => vi.unstubAllGlobals())

it('opens a PDF with the fallback MIME type and releases the URL on unmount', async () => {
  const create = vi.fn(() => 'blob:invoice')
  const revoke = vi.fn()
  vi.stubGlobal('URL', class extends URL {
    static override createObjectURL = create
    static override revokeObjectURL = revoke
  })
  const load = async () => ({ file_name: 'bill.pdf', file_bytes_base64: btoa('%PDF-') })
  const view = render(<EinvoicePdfDialog title="Invoice" fileName="test.pdf" load={load} onClose={vi.fn()} />)
  expect((await screen.findByTitle('Invoice')).getAttribute('src')).toBe('blob:invoice')
  expect(create).toHaveBeenCalledWith(expect.objectContaining({ type: 'application/pdf', size: 5 }))
  expect(revoke).not.toHaveBeenCalled()
  view.unmount()
  expect(revoke).toHaveBeenCalledWith('blob:invoice')
})
