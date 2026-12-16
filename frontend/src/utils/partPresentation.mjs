export function partName(part, language) {
  return (language === 'ar' && part?.name_ar?.trim()) || part?.name
}

export function partImageSelectionError(file) {
  if (!file) return ''
  if (file.size > 2 * 1024 * 1024) return 'Choose an image no larger than 2 MB.'
  const extension = file.name.match(/\.([^.]+)$/)?.[1]?.toLowerCase()
  const mime = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', webp: 'image/webp' }
  if (!Object.hasOwn(mime, extension) || (file.type && file.type !== mime[extension])) {
    return 'Choose a valid JPEG, PNG, or WebP image with a matching extension.'
  }
  return ''
}
