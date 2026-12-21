import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'

type ReportRange = { from: string; to: string }

/** Read legacy link dates when the report opens. Each screen supplies its own default period. */
export function useReportRange(defaultRange: ReportRange) {
  const [params] = useSearchParams()
  return useState(() => ({
    from: params.get('from') ?? defaultRange.from,
    to: params.get('to') ?? defaultRange.to,
  }))
}
