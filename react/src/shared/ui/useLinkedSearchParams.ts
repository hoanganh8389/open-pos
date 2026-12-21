import { createContext, useContext, useMemo } from 'react'
import { useSearchParams } from 'react-router-dom'

export const TabSearchContext = createContext<string | null>(null)

/** A hosted view reads its tab link, while a standalone view reads the router URL. */
export function useLinkedSearchParams() {
  const tabSearch = useContext(TabSearchContext)
  const [params] = useSearchParams()
  return useMemo(() => tabSearch === null ? params : new URLSearchParams(tabSearch), [params, tabSearch])
}
