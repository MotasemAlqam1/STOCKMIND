import { useEffect, useState } from 'react'
import { useLocation } from 'react-router'
import { LocaleContext, ThemeContext } from './contexts'
import { arabic } from '../locales/ar'
import { english } from '../locales/en'
import { companyArabic, companyEnglish } from '../locales/company'
import { intelligenceArabic, intelligenceEnglish } from '../locales/intelligence'
import { operationsArabic } from '../locales/operations'
import { procurementArabic, procurementEnglish } from '../locales/procurement'
import { paymentsAiArabic } from '../locales/paymentsAi'
import { dateTime, money } from '../utils/format'

const publicTitles = {
  '/': ['Smart Auto Parts Warehouse Management', 'إدارة ذكية لمستودعات قطع السيارات'],
  '/login': ['Sign in', 'تسجيل الدخول'],
  '/register-company': ['Register a company', 'تسجيل شركة'],
  '/change-password': ['Change password', 'تغيير كلمة المرور'],
  '/account-status': ['Company account status', 'حالة حساب الشركة'],
  '/forbidden': ['Access denied', 'الوصول مرفوض'],
}

export function Preferences({ children }) {
  const { pathname } = useLocation()
  const companyArea = pathname.startsWith('/company') || ['/account-status', '/change-password'].includes(pathname)
  const procurementArea = /^\/company\/(purchase-orders|shipments)(\/|$)/.test(pathname)
  const [theme, setTheme] = useState(() => localStorage.getItem('stockmind.theme') === 'dark' ? 'dark' : 'light')
  const [language, setLanguage] = useState(() => localStorage.getItem('stockmind.language') === 'ar' ? 'ar' : 'en')

  useEffect(() => {
    document.documentElement.dataset.theme = theme
    localStorage.setItem('stockmind.theme', theme)
  }, [theme])

  useEffect(() => {
    document.documentElement.lang = language
    document.documentElement.dir = language === 'ar' ? 'rtl' : 'ltr'
    localStorage.setItem('stockmind.language', language)
  }, [language])

  useEffect(() => {
    const [englishTitle, arabicTitle] = publicTitles[pathname] ?? (companyArea ? ['Company Administration', 'إدارة الشركة']
      : pathname.startsWith('/platform') ? ['Platform Administration', 'إدارة المنصة'] : ['Page not found', 'الصفحة غير موجودة'])
    const title = language === 'ar' ? arabicTitle : englishTitle
    document.title = 'STOCKMIND · ' + title
  }, [companyArea, language, pathname])

  const translate = (label, values = {}) => {
    const operationsLabel = companyArea ? operationsArabic[label] ?? procurementArabic[label] : undefined
    const text = (language === 'ar' ? (procurementArea ? procurementArabic[label] : undefined)
      ?? (companyArea ? paymentsAiArabic[label] : undefined) ?? companyArabic[label] ?? (companyArea ? intelligenceArabic[label] : undefined) ?? operationsLabel ?? arabic[label]
      : (procurementArea ? procurementEnglish[label] : undefined)
      ?? companyEnglish[label] ?? (companyArea ? intelligenceEnglish[label] : undefined) ?? english[label]) ?? label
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
