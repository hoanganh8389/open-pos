import Dexie, { type EntityTable } from 'dexie'

// IndexedDB của máy bán hàng (docs 07 §1). Hiện có giỏ hàng; catalog, định nghĩa KM và hàng đợi đơn offline thêm sau.
// Đổi cấu trúc thì tăng version và khai lại stores, không sửa version cũ.

const CART_TABLE = 'cartTabs'

type KeyValue = { key: string; value: unknown }

export class PosDb extends Dexie {
  kv!: EntityTable<KeyValue, 'key'>

  constructor(name = 'tgs-pos') {
    super(name)
    this.version(1).stores({
      [CART_TABLE]: 'id, updatedAt',
      kv: 'key',
    })
  }

  cartTable<Row extends { id: string }>() {
    return this.table<Row, string>(CART_TABLE)
  }
}

export const posDb = new PosDb()
