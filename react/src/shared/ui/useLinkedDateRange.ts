import { useState } from 'react'
import { useLinkedSearchParams } from './useLinkedSearchParams'

type DateRange = { from: string; to: string }

/** Read legacy link dates when the screen opens. Each screen supplies its default period. */
export function useLinkedDateRange(defaultRange: DateRange) {
  const params = useLinkedSearchParams()
  return useState(() => ({
    from: params.get('from') ?? defaultRange.from,
    to: params.get('to') ?? defaultRange.to,
  }))
}
