import type { EinvoicePdf } from '@/api/backofficeWp'

/** PDF base64 của plugin → Blob URL (thu hồi khi đóng). */
export function pdfBlobUrl(pdf: Pick<EinvoicePdf, 'file_bytes_base64' | 'mime_type'>): string {
  const bin = atob(pdf.file_bytes_base64)
  const bytes = new Uint8Array(bin.length)
  for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i)
  return URL.createObjectURL(new Blob([bytes], { type: pdf.mime_type || 'application/pdf' }))
}
