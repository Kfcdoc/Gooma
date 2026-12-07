import type { BudgetExtra } from './api'

/** Mismas reglas de RN-15 que usa el backend, para el total en vivo. */

export interface BudgetComputation {
  baseCostCents: number
  extrasCents: number
  subtotalCents: number
  taxCents: number
  totalCents: number
  totalWithoutOptionalCents: number
  lines: Array<BudgetExtra & { amount_cents: number }>
}

export const DEFAULT_EXTRAS: BudgetExtra[] = [
  {
    code: 'imprevistos',
    name: 'Imprevistos',
    percent: 10,
    type: 'necesario',
    applies_to: 'costo_base',
    active: true,
  },
  {
    code: 'riesgo_tecnologico',
    name: 'Riesgo tecnológico',
    percent: 5,
    type: 'opcional',
    applies_to: 'costo_base',
    active: true,
  },
  {
    code: 'margen_ganancia',
    name: 'Margen de ganancia',
    percent: 15,
    type: 'necesario',
    applies_to: 'costo_base',
    active: true,
  },
  {
    code: 'iva',
    name: 'IVA',
    percent: 16,
    type: 'necesario',
    applies_to: 'base_mas_extras',
    active: true,
  },
]

export function decimalToCents(value: string): number {
  const normalized = value.trim().replace(',', '.')
  if (normalized === '' || Number.isNaN(Number(normalized))) return 0
  return Math.round(Number(normalized) * 100)
}

export function centsToDecimal(cents: number): string {
  return (cents / 100).toFixed(2)
}

function percent(baseCents: number, percentValue: number): number {
  return Math.floor((baseCents * percentValue + 50) / 100)
}

export function computeBudget(baseCost: string, extras: BudgetExtra[]): BudgetComputation {
  const baseCostCents = Math.max(0, decimalToCents(baseCost))
  const active = extras.filter((extra) => extra.active)
  const baseExtras = active.filter((extra) => extra.applies_to !== 'base_mas_extras')
  const taxExtras = active.filter((extra) => extra.applies_to === 'base_mas_extras')

  let extrasCents = 0
  for (const extra of baseExtras) {
    extrasCents += percent(baseCostCents, extra.percent)
  }

  const subtotalCents = baseCostCents + extrasCents
  let taxCents = 0
  for (const extra of taxExtras) {
    taxCents += percent(subtotalCents, extra.percent)
  }

  const lines = extras.map((extra) => {
    const isTax = extra.applies_to === 'base_mas_extras'
    const amount = extra.active
      ? percent(isTax ? subtotalCents : baseCostCents, extra.percent)
      : 0

    return { ...extra, amount_cents: amount }
  })

  // Escenario sin extras opcionales (p. ej. riesgo tecnológico): se excluyen y
  // se recalcula el IVA sobre el subtotal restante, igual que BudgetCalculator.
  const necessaryBaseExtras = baseExtras.filter((extra) => extra.type !== 'opcional')
  let necessaryExtrasCents = 0
  for (const extra of necessaryBaseExtras) {
    necessaryExtrasCents += percent(baseCostCents, extra.percent)
  }
  const necessarySubtotalCents = baseCostCents + necessaryExtrasCents
  let necessaryTaxCents = 0
  for (const extra of taxExtras) {
    necessaryTaxCents += percent(necessarySubtotalCents, extra.percent)
  }

  return {
    baseCostCents,
    extrasCents,
    subtotalCents,
    taxCents,
    totalCents: subtotalCents + taxCents,
    totalWithoutOptionalCents: necessarySubtotalCents + necessaryTaxCents,
    lines,
  }
}
