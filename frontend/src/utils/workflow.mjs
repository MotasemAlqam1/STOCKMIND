// All supplier prices use the API's three-decimal scale. Never send previews back.
export function orderPreview(lines, fallbackCurrency) {
  const currency = lines[0]?.currency ?? fallbackCurrency
  const amounts = lines.map(({ part, quantity, cost, minimum, currency: code }) => {
    if (!part || !currency || (code ?? fallbackCurrency) !== currency ||
      !/^\d{1,9}(\.\d{1,3})?$/.test(cost) || !/^\d+$/.test(quantity) ||
      Number(quantity) < (minimum ?? 1) || Number(quantity) > 4294967295) return null
    const [units, fraction = ''] = String(cost).split('.')
    const price = BigInt(units + fraction.padEnd(3, '0'))
    return price ? price * BigInt(quantity) : null
  })
  const decimal = value => value == null ? null : String(value / 1000n) + '.' + String(value % 1000n).padStart(3, '0')
  const total = amounts.length && !amounts.includes(null) ? amounts.reduce((a, b) => a + b) : null
  return { currency, amounts: amounts.map(decimal), total: decimal(total) }
}

export function documentNumber(prefix, today = new Date()) {
  // Suggestions avoid a shared counter. The database enforces uniqueness within a company.
  const suffix = crypto.getRandomValues(new Uint32Array(1))[0]
  return [prefix, today.getFullYear(), String(suffix).padStart(4, '0')].join('-')
}

export function acceptedUnits(gross, rejected, available) {
  if (!/^\d+$/.test(gross) || !/^\d+$/.test(rejected) || Number(gross) < 1 ||
    Number(gross) > available || Number(rejected) > Number(gross)) return null
  return Number(gross) - Number(rejected)
}

export function shipmentStage({ status, items }) {
  if (status === 'confirmed') return 3
  if (status !== 'draft') return -1
  if (!items.length) return 0
  return items.every(item => item.accepted_quantity === item.allocated_quantity) ? 2 : 1
}
