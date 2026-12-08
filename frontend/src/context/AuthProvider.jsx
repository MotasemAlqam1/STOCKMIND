import { useCallback, useEffect, useRef, useState } from 'react'
import { AuthContext } from './contexts'
import { currentUser, loginAccount, logoutAccount } from '../services/authService'
import { accountStatus } from '../services/company'
import { useResource } from '../hooks/useResource'

export function AuthProvider({ children }) {
  const [state, setState] = useState({ phase: 'loading', user: null, error: null })
  const version = useRef(0)
  const pendingRestore = useRef(null)
  const companyStatus = useResource(accountStatus.get,
    state.user ? [state.user.id, state.user.company_id, state.user.must_change_password].join('/') : '',
    state.phase === 'ready' && state.user?.role === 'company_admin')
  const refreshCompanyStatus = companyStatus.refresh

  const restore = useCallback(async () => {
    pendingRestore.current?.abort()
    const controller = new AbortController()
    pendingRestore.current = controller
    const { signal } = controller
    const request = ++version.current
    try {
      const user = await currentUser(signal)
      if (request !== version.current || signal.aborted) return null
      setState({ phase: 'ready', user, error: null })
      return user
    } catch (error) {
      if (request !== version.current || signal.aborted) return null
      const status = error.response?.status
      setState({ phase: status === 401 ? 'ready' : status === 403 ? 'forbidden' : 'error', user: null, error })
      return null
    }
  }, [])

  useEffect(() => {
    let mounted = true
    const signedOut = () => {
      version.current += 1
      pendingRestore.current?.abort()
      setState({ phase: 'ready', user: null, error: null })
    }
    const verify = () => { void restore() }
    const restricted = event => {
      refreshCompanyStatus()
      if (event.detail === 'password_change_required') {
        setState({ phase: 'loading', user: null, error: null })
        void restore()
      }
    }
    window.addEventListener('stockmind:unauthenticated', signedOut)
    window.addEventListener('stockmind:verify-session', verify)
    window.addEventListener('stockmind:company-restricted', restricted)
    void Promise.resolve().then(() => {
      if (mounted) return restore()
    })
    return () => {
      mounted = false
      pendingRestore.current?.abort()
      window.removeEventListener('stockmind:unauthenticated', signedOut)
      window.removeEventListener('stockmind:verify-session', verify)
      window.removeEventListener('stockmind:company-restricted', restricted)
    }
  }, [restore, refreshCompanyStatus])

  async function login(credentials) {
    pendingRestore.current?.abort()
    version.current += 1
    const user = await loginAccount(credentials)
    pendingRestore.current?.abort()
    version.current += 1
    setState({ phase: 'ready', user, error: null })
    return user
  }

  async function logout() {
    try {
      await logoutAccount()
    } catch (error) {
      if (error.response?.status !== 401) throw error
    }
    version.current += 1
    pendingRestore.current?.abort()
    setState({ phase: 'ready', user: null, error: null })
  }

  function retry() {
    setState({ phase: 'loading', user: null, error: null })
    void restore()
  }

  return <AuthContext.Provider value={{
    ...state, authenticated: state.user !== null, isPlatform: state.user?.role === 'super_admin',
    login, logout, retry, refreshUser: restore, companyStatus,
  }}>{children}</AuthContext.Provider>
}
