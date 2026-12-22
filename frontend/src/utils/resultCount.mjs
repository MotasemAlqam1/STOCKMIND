export function resultCountLabel(total, language) {
  const category = new Intl.PluralRules(language).select(total)
  if (language === 'ar') {
    if (category === 'zero') return 'No results'
    if (category === 'one') return 'One result'
    if (category === 'two') return 'Two results'
    if (category === 'few') return '{count} results'
    return '{count} result'
  }
  return category === 'one' ? '{count} result' : '{count} results'
}
