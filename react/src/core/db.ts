import Dexie, { type EntityTable } from 'dexie'
import type { InvoiceTab } from '@/features/cart/cartLogic'

// IndexedDB của máy bán hàng (docs 07 §1). Hiện có giỏ hàng; catalog, định nghĩa KM và hàng đợi đơn offline thêm sau.
// Đổi cấu trúc thì tăng version và khai lại stores, không sửa version cũ.

type KeyValue = { key: string; value: unknown }

export class PosDb extends Dexie {
  cartTabs!: EntityTable<InvoiceTab, 'id'>
  kv!: EntityTable<KeyValue, 'key'>

  constructor(name = 'tgs-pos') {
    super(name)
    this.version(1).stores({
      cartTabs: 'id, updatedAt',
      kv: 'key',
    })
  }
}

export const posDb = new PosDb()
