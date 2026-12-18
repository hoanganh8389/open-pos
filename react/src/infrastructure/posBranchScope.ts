import { DEMO_BRANCH_CODE, IS_STANDALONE_DEMO } from './demoIdentity'
import { BOOT } from './posBoot'

function catalogBranch(branch: string | null): string | null {
  return branch ?? BOOT?.branchCode ?? (IS_STANDALONE_DEMO ? DEMO_BRANCH_CODE : null)
}

export function posBranchScope(branch: string | null): string | null {
  const code = catalogBranch(branch)
  if (!code) return null
  return JSON.stringify([BOOT?.blogId ?? null, code.toUpperCase()])
}
