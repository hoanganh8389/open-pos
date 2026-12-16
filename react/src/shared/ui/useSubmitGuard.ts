import { useRef, useState } from 'react'

// A ref also blocks a second submit in the same render, before disabled reaches the DOM.
export function useSubmitGuard() {
  const pending = useRef(false)
  const [busy, setBusy] = useState(false)

  async function run(action: () => Promise<void>) {
    if (pending.current) return
    pending.current = true
    setBusy(true)
    try {
      await action()
    } finally {
      pending.current = false
      setBusy(false)
    }
  }

  return { busy, run, isPending: () => pending.current }
}
