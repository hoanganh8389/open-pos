import type { Bootstrap } from '@/api/types'
import { posDb } from '@/infrastructure/posDb'

type SnapshotScope = {
  branch: string | null
  user: string | null
  wordpress: string | null
}

type BootSnapshot = { day: string; data: Bootstrap }

function snapshotKey(scope: SnapshotScope): string | null {
  if (!scope.branch || (!scope.user && !scope.wordpress)) return null
  return 'bootstrapSnapshot:v2:' + JSON.stringify([scope.branch.toUpperCase(), scope.wordpress, scope.user])
}

export async function saveBootSnapshot(scope: SnapshotScope, data: Bootstrap, day: string): Promise<void> {
  const key = snapshotKey(scope)
  if (!key || !scope.user || scope.branch?.toUpperCase() !== data.branch?.code?.toUpperCase()) return
  const snapshot = { day, data } satisfies BootSnapshot
  try {
    // The WordPress shell can identify the same operator after F5 before accounting sign-in succeeds.
    const shellKey = scope.wordpress ? snapshotKey({ ...scope, user: null }) : null
    await posDb.transaction('rw', posDb.kv, () => posDb.kv.bulkPut([
      { key, value: snapshot },
      ...(shellKey ? [{ key: shellKey, value: snapshot }] : []),
    ]))
  } catch {
    // IndexedDB can be unavailable. Keep the online response usable.
  }
}

export async function loadBootSnapshot(scope: SnapshotScope, day: string): Promise<Bootstrap | null> {
  const key = snapshotKey(scope)
  if (!key) return null
  try {
    const row = await posDb.kv.get(key)
    const snapshot = row?.value as BootSnapshot | undefined
    return snapshot?.day === day ? snapshot.data : null
  } catch {
    return null
  }
}
