import { useRef, useState } from 'react'
import { normalizeError } from '../utils/errors'

export function useAction() {
  const running = useRef(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)

  async function run(work, success, conflict) {
    if (running.current || (error?.retryAt && Date.now() < error.retryAt)) return
    running.current = true
    setBusy(true)
    setError(null)
    try {
      const value = await work()
      await success?.(value)
    } catch (failure) {
      const normalized = normalizeError(failure)
      setError(normalized)
      if (normalized.status === 409) conflict?.()
    } finally {
      running.current = false
      setBusy(false)
    }
  }

  return { busy, error, run, reset: () => setError(null) }
}
