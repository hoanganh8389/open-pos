import { setupServer } from 'msw/node'
import { handlers } from './handlers'

// Fake API cho Vitest: cùng handler với bản trình duyệt.
export const server = setupServer(...handlers)
