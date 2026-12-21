import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'

type DateRange = { from: string; to: string }

/** Read legacy link dates when the screen opens. Each screen supplies its default period. */
export function useLinkedDateRange(defaultRange: DateRange) {
  const [params] = useSearchParams()
  return useState(() => ({
    from: params.get('from') ?? defaultRange.from,
    to: params.get('to') ?? defaultRange.to,
  }))
}
