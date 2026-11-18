import { describe, expect, it } from 'vitest'
import type { Product } from '@/api/types'
import products from '@/mocks/fixtures/products.json'
import { buildCatalogIndex, findExact, searchCatalog } from './searchCatalog'

const p = (sku: string, name: string, barcode = sku): Product => ({
  id: sku, sku, name, unitName: 'Hộp', price: 1000, taxRate: 8, groupCode: '', barcode, variant: 'normal' as const, sendTax: true,
})

describe('searchCatalog', () => {
  const index = buildCatalogIndex([
    p('100021001', 'Biomil Plus 1 400g'),
    p('100021002', 'Biomil Plus 1 800g'),
    p('160219001', 'Kun XX Mì DD Phô mai Hoàng Kim 57gx24', '8934567000011/8934567000028'),
    p('140054001', 'Phô Mai Vinamilk 120g'),
  ])

  it('gõ không dấu, không cần đúng thứ tự từ', () => {
    expect(searchCatalog(index, 'mai pho').map((x) => x.sku).sort()).toEqual(['140054001', '160219001'])
  })

  it('tên bắt đầu bằng từ đầu tiên xếp trước', () => {
    expect(searchCatalog(index, 'pho mai')[0]!.sku).toBe('140054001')
  })

  it('trùng mã đứng đầu, rồi tới mã bắt đầu bằng chuỗi gõ', () => {
    expect(searchCatalog(index, '100021002').map((x) => x.sku)).toEqual(['100021002'])
    expect(searchCatalog(index, '10002').map((x) => x.sku)).toEqual(['100021001', '100021002'])
  })

  it('barcode nhiều mã cách nhau bằng /', () => {
    expect(findExact(index, '8934567000028')?.sku).toBe('160219001')
    expect(findExact(index, ' 8934567000011 ')?.sku).toBe('160219001')
  })

  it('chuỗi rỗng không trả gì', () => {
    expect(searchCatalog(index, '   ')).toEqual([])
  })

  it('đủ nhanh trên catalog thật (~7.500 mã)', () => {
    const real = buildCatalogIndex(products as Product[])
    const t0 = performance.now()
    for (const q of ['sua', 'pho mai', 'biomil plus', '1000', 'kun', 'abc xyz']) searchCatalog(real, q)
    expect((performance.now() - t0) / 6).toBeLessThan(50)
  })
})
