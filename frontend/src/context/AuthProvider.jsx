import { useCallback, useEffect, useRef, useState } from 'react'
import { useLocation } from 'react-router'
import { AuthContext } from './contexts'
import { currentUser, loginAccount, logoutAccount } from '../services/authService'
import { workspaceAccess } from '../services/company'
import { validWorkspaceAccess } from './workspaceAccess.mjs'

const initial = { phase: 'loading', user: null, access: null, error: null }
const signedOut = { phase: 'ready', user: null, access: null, error: null }
const accessInterval = 30000

export function AuthProvider({ children }) {
  const [state, setState] = useState(initial)
  const current = useRef(initial)
  const pending = useRef(null)
  const lastChecked = useRef(0)
  const { pathname } = useLocation()

  const publish = useCallback(next => {
    current.current = next
    setState(next)
  }, [])

  const cancel = useCallback(() => {
    pending.current?.controller.abort()
    pending.current = null
  }, [])

  const load = useCallback(({ knownUser, verifyIdentity = false, blocking = false, minimumAge = 0, afterDenial = false } = {}) => {
    const previous = current.current
    const active = pending.current
    if (!knownUser && active && (!verifyIdentity || active.verifyIdentity) && (!afterDenial || active.afterDenial)) {
      if (blocking && previous.phase === 'ready') publish({ ...previous, phase: 'loading', access: null })
      return active.promise
    }
    if (!knownUser && !verifyIdentity && minimumAge && previous.phase === 'ready'
      && Date.now() - lastChecked.current < minimumAge) return Promise.resolve(previous.user)

    // A read started before the denial may still return the prior authorization snapshot.
    const checkIdentity = verifyIdentity || (afterDenial && active?.verifyIdentity === true)
    cancel()
    if (blocking) publish({ ...previous, phase: 'loading', access: null, error: null })
    const controller = new AbortController()
    const { signal } = controller
    const promise = Promise.resolve().then(async () => {
      try {
        const user = knownUser ?? (checkIdentity ? await currentUser(signal) : previous.user)
        if (signal.aborted) return null
        if (!user) {
          publish(signedOut)
          return null
        }
        const access = user.role === 'super_admin' ? null : await workspaceAccess.get('', signal)
        if (signal.aborted) return null
        if (user.role !== 'super_admin' && !validWorkspaceAccess(access, user)) throw new Error('Invalid workspace access response')
        const updated = access ? {
          ...user, role: access.role, must_change_password: access.must_change_password,
          company: { ...user.company, status: access.company_status },
        } : user
        lastChecked.current = Date.now()
        publish({ phase: 'ready', user: updated, access, error: null })
        return updated
      } catch (error) {
        if (signal.aborted) return null
        const status = error.response?.status
        publish({ phase: status === 401 ? 'ready' : status === 403 ? 'forbidden' : 'error', user: null, access: null, error })
        return null
      } finally {
        if (pending.current?.controller === controller) pending.current = null
      }
    })
    pending.current = { controller, promise, verifyIdentity: checkIdentity, afterDenial }
    return promise
  }, [cancel, publish])

  const refreshUser = useCallback(() => load({ verifyIdentity: true }), [load])
  const retry = useCallback(() => load({ verifyIdentity: true, blocking: true }), [load])
  // Account pages can refresh access after an acknowledged payment without remounting the checkout form.
  const refreshAccess = useCallback(() => load(), [load])
  const checkAccess = useCallback(() => {
    if (current.current.phase === 'ready' && current.current.user && current.current.user.role !== 'super_admin'
      && document.visibilityState === 'visible') void load({ minimumAge: 5000 })
  }, [load])

  useEffect(() => {
    let mounted = true
    const endSession = () => { cancel(); publish(signedOut) }
    const verify = () => { void refreshUser() }
    const denied = event => {
      if (!current.current.user || current.current.user.role === 'super_admin') return
      const restricted = ['password_change_required', 'company_inactive', 'subscription_inactive'].includes(event.detail)
      void load({ blocking: restricted, afterDenial: true })
    }
    window.addEventListener('stockmind:unauthenticated', endSession)
    window.addEventListener('stockmind:verify-session', verify)
    window.addEventListener('stockmind:company-access-denied', denied)
    window.addEventListener('focus', checkAccess)
    document.addEventListener('visibilitychange', checkAccess)
    const timer = window.setInterval(checkAccess, accessInterval)
    void Promise.resolve().then(() => { if (mounted) void retry() })
    return () => {
      mounted = false
      cancel()
      window.removeEventListener('stockmind:unauthenticated', endSession)
      window.removeEventListener('stockmind:verify-session', verify)
      window.removeEventListener('stockmind:company-access-denied', denied)
      window.removeEventListener('focus', checkAccess)
      document.removeEventListener('visibilitychange', checkAccess)
      window.clearInterval(timer)
    }
  }, [cancel, checkAccess, load, publish, refreshUser, retry])

  useEffect(() => { checkAccess() }, [pathname, checkAccess])

  async function login(credentials) {
    cancel()
    const user = await loginAccount(credentials)
    return load({ knownUser: user, blocking: true })
  }

  async function logout() {
    try {
      await logoutAccount()
    } catch (error) {
      if (error.response?.status !== 401) throw error
    }
    cancel()
    publish(signedOut)
  }

  const companyStatus = { data: state.access, loading: state.phase === 'loading', error: null, refresh: refreshAccess }
  return <AuthContext.Provider value={{
    ...state, authenticated: state.user !== null, isPlatform: state.user?.role === 'super_admin',
    login, logout, retry, refreshUser, refreshAccess, companyStatus,
  }}>{children}</AuthContext.Provider>
}
