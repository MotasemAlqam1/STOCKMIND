export function floorLabel(floor, number) {
  if (floor?.floor_number == null) return floor?.name ?? '—'
  return `${floor.name} (${number(floor.floor_number)})`
}

export function shelfLabel(shelf, number) {
  if (!shelf) return '—'
  return `${[shelf.warehouse?.name, shelf.warehouse?.code].filter(Boolean).join(' · ')} / ${floorLabel(shelf.floor, number)} / ${shelf.code}`
}
