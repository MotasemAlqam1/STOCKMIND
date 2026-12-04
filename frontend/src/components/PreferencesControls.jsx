import { Languages, Moon, Sun } from 'lucide-react'
import { useLocale, useTheme } from '../context/contexts'
import { IconButton } from './ui'

export function PreferencesControls() {
  const { language, setLanguage, t } = useLocale()
  const { theme, toggleTheme } = useTheme()
  return <div className="preference-controls">
    <IconButton title={t(theme === 'light' ? 'Switch to dark mode' : 'Switch to light mode')} onClick={toggleTheme}>
      {theme === 'light' ? <Moon size={18} /> : <Sun size={18} />}
    </IconButton>
    <button type="button" className="language-button" aria-label={t('Switch language')}
      onClick={() => setLanguage(language === 'en' ? 'ar' : 'en')}>
      <Languages size={18} aria-hidden="true" /><span lang={language === 'en' ? 'ar' : 'en'}>{language === 'en' ? 'العربية' : 'English'}</span>
    </button>
  </div>
}
