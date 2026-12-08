import { useCallback, useEffect, useMemo, useState } from 'react'
import { normalizeError } from '../utils/errors'

export function useResource(loader, argument = '', enabled = true, version = 0) {
  const [revision, setRevision] = useState(0)
  const refresh = useCallback(() => setRevision(value => value + 1), [])
  const request = useMemo(() => ({ loader, argument, revision, enabled, version }), [loader, argument, revision, enabled, version])
  const [result, setResult] = useState(null)

  useEffect(() => {
    if (!request.enabled) return
    const controller = new AbortController()
    request.loader(request.argument, controller.signal).then(
      data => { if (!controller.signal.aborted) setResult({ request, data, error: null }) },
      error => { if (!controller.signal.aborted) setResult({ request, data: null, error: normalizeError(error) }) },
    )
    return () => controller.abort()
  }, [request])

  const current = enabled && result?.request === request
  return {
    data: current ? result.data : null, error: current ? result.error : null,
    loading: enabled && !current, refresh,
  }
}
