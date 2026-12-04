import { useCallback, useEffect, useRef, useState } from 'react'
import { AuthContext } from './contexts'
import { currentUser, loginAccount, logoutAccount } from '../services/authService'

export function AuthProvider({ children }) {
  const [state, setState] = useState({ phase: 'loading', user: null, error: null })
  const version = useRef(0)

  const restore = useCallback(async signal => {
    const request = ++version.current
    try {
      const user = await currentUser(signal)
      if (request === version.current && !signal?.aborted) setState({ phase: 'ready', user, error: null })
      return user
    } catch (error) {
      if (request !== version.current || signal?.aborted) return null
      const status = error.response?.status
      setState({ phase: status === 401 ? 'ready' : status === 403 ? 'forbidden' : 'error', user: null, error })
      return null
    }
  }, [])

  useEffect(() => {
    const controller = new AbortController()
    const signedOut = () => {
      version.current += 1
      setState({ phase: 'ready', user: null, error: null })
    }
    const verify = () => { void restore() }
    window.addEventListener('stockmind:unauthenticated', signedOut)
    window.addEventListener('stockmind:verify-session', verify)
    void Promise.resolve().then(() => {
      if (!controller.signal.aborted) return restore(controller.signal)
    })
    return () => {
      controller.abort()
      window.removeEventListener('stockmind:unauthenticated', signedOut)
      window.removeEventListener('stockmind:verify-session', verify)
    }
  }, [restore])

  async function login(credentials) {
    const user = await loginAccount(credentials)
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
    setState({ phase: 'ready', user: null, error: null })
  }

  function retry() {
    setState({ phase: 'loading', user: null, error: null })
    void restore()
  }

  return <AuthContext.Provider value={{
    ...state, authenticated: state.user !== null, isPlatform: state.user?.role === 'super_admin',
    login, logout, retry, refreshUser: restore,
  }}>{children}</AuthContext.Provider>
}
