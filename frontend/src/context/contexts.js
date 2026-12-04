import { createContext, useContext } from 'react'

export const AuthContext = createContext(null)
export const ThemeContext = createContext(null)
export const LocaleContext = createContext(null)

export const useAuth = () => useContext(AuthContext)
export const useTheme = () => useContext(ThemeContext)
export const useLocale = () => useContext(LocaleContext)
