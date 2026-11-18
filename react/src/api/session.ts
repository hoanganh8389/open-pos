import { create } from 'zustand'
import { uuidv7 } from '@tgs/pos-core'
import type { AuthTokens, BranchRef, SessionUser } from './types'

// Phiên đăng nhập chỉ giữ trong bộ nhớ, không ghi JWT xuống localStorage.
// Chỉ id máy được lưu lại để server nhận ra máy và cấp dải số phiếu.

type SessionState = {
  accessToken: string | null
  refreshToken: string | null
  user: SessionUser | null
  branches: BranchRef[]
  branchCode: string | null
  signIn: (tokens: AuthTokens) => void
  setTokens: (accessToken: string, refreshToken: string) => void
  signOut: () => void
}

export const useSession = create<SessionState>((set) => ({
  accessToken: null,
  refreshToken: null,
  user: null,
  branches: [],
  branchCode: null,
  signIn: (t) =>
    set({
      accessToken: t.accessToken,
      refreshToken: t.refreshToken,
      user: t.user,
      branches: t.branches,
      branchCode: t.branches[0]?.code ?? null,
    }),
  setTokens: (accessToken, refreshToken) => set({ accessToken, refreshToken }),
  signOut: () => set({ accessToken: null, refreshToken: null, user: null, branches: [], branchCode: null }),
}))

const DEVICE_KEY = 'tgs_pos_device_id'
let deviceId: string | null = null

export function getDeviceId(): string {
  if (deviceId) return deviceId
  try {
    deviceId = localStorage.getItem(DEVICE_KEY)
    if (!deviceId) {
      deviceId = uuidv7()
      localStorage.setItem(DEVICE_KEY, deviceId)
    }
  } catch {
    deviceId ??= uuidv7()
  }
  return deviceId
}
