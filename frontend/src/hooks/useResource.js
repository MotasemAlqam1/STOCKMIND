import { useCallback, useEffect, useMemo, useState } from 'react'
import { normalizeError } from '../utils/errors'

export function useResource(loader, argument = '', enabled = true, version = 0, retainPrevious = false) {
  const [revision, setRevision] = useState(0)
  const refresh = useCallback(() => setRevision(value => value + 1), [])
  const request = useMemo(() => ({ loader, argument, revision, enabled, version }), [loader, argument, revision, enabled, version])
  const [result, setResult] = useState(null)

  useEffect(() => {
    if (!request.enabled) return
    const controller = new AbortController()
    request.loader(request.argument, controller.signal).then(
      data => { if (!controller.signal.aborted) setResult({ request, data, error: null }) },
      failure => {
        if (controller.signal.aborted) return
        const error = normalizeError(failure)
        setResult(previous => ({
          request, data: null, error,
          retained: retainPrevious && (!error.status || error.status === 422 || error.status >= 500)
            ? (previous?.data != null ? previous : previous?.retained)
            : null,
        }))
      },
    )
    return () => controller.abort()
  }, [request, retainPrevious])

  const current = enabled && result?.request === request
  const lastSuccess = result?.data != null ? result : result?.retained
  const displayed = current && result.data != null ? result
    : enabled && retainPrevious && lastSuccess?.request.loader === loader ? lastSuccess : null
  return {
    data: displayed?.data ?? null, dataArgument: displayed?.request.argument,
    error: current ? result.error : null,
    loading: enabled && !current, refresh,
  }
}
