import { useEffect, useState } from 'react'
import { LocaleContext, ThemeContext } from './contexts'
import { arabic } from '../locales/ar'
import { english } from '../locales/en'
import { dateTime, money } from '../utils/format'

export function Preferences({ children }) {
  const [theme, setTheme] = useState(() => localStorage.getItem('stockmind.theme') === 'dark' ? 'dark' : 'light')
  const [language, setLanguage] = useState(() => localStorage.getItem('stockmind.language') === 'ar' ? 'ar' : 'en')

  useEffect(() => {
    document.documentElement.dataset.theme = theme
    localStorage.setItem('stockmind.theme', theme)
  }, [theme])

  useEffect(() => {
    document.documentElement.lang = language
    document.documentElement.dir = language === 'ar' ? 'rtl' : 'ltr'
    document.title = language === 'ar' ? 'STOCKMIND · إدارة المنصة' : 'STOCKMIND · Platform Administration'
    localStorage.setItem('stockmind.language', language)
  }, [language])

  const translate = (label, values = {}) => {
    const text = (language === 'ar' ? arabic[label] : english[label]) ?? label
    return typeof text === 'string' ? text.replace(/\{(\w+)\}/g, (_, key) => values[key] ?? '') : text
  }

  return <ThemeContext.Provider value={{ theme, toggleTheme: () => setTheme(value => value === 'light' ? 'dark' : 'light') }}>
    <LocaleContext.Provider value={{
      language, setLanguage, t: translate,
      date: (value, withTime) => dateTime(value, language, withTime),
      currency: (value, code) => money(value, code, language),
      number: value => value == null ? '—' : new Intl.NumberFormat(language).format(value),
    }}>{children}</LocaleContext.Provider>
  </ThemeContext.Provider>
}
