import type { Order } from '@/api/types'

export const STATUS_LABEL: Record<Order['status'], string> = { completed: 'Hoàn tất', awaiting_payment: 'Chờ QR', cancelled: 'Đã huỷ' }
