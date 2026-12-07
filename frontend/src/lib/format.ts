/** Formato de importes, fechas y porcentajes para toda la interfaz. */

export function formatAmount(amount: string | number | null | undefined): string {
  const value = Number(amount ?? 0)
  return new Intl.NumberFormat('es-MX', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(Number.isFinite(value) ? value : 0)
}

export function formatCentsAmount(cents: number | null | undefined): string {
  return formatAmount((cents ?? 0) / 100)
}

export function formatMoney(amount: string | number | null | undefined, currency: string): string {
  return `${currency} ${formatAmount(amount)}`
}

export function formatCents(cents: number | null | undefined, currency: string): string {
  return formatMoney((cents ?? 0) / 100, currency)
}

export function formatHours(hours: string | number | null | undefined): string {
  const value = Number(hours ?? 0)
  return `${new Intl.NumberFormat('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value)} h`
}

export function formatDate(value: string | null | undefined): string {
  if (!value) return '—'
  const date = new Date(value.length <= 10 ? `${value}T12:00:00` : value)
  if (Number.isNaN(date.getTime())) return value
  return new Intl.DateTimeFormat('es-MX', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(date)
}

export function formatDateTime(value: string | null | undefined): string {
  if (!value) return '—'
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value
  return new Intl.DateTimeFormat('es-MX', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date)
}

export function statusLabel(status: string): string {
  if (status === 'active') return 'Activo'
  if (status === 'closed') return 'Cerrado'
  if (status === 'emitida') return 'Emitida'
  if (status === 'cancelada') return 'Cancelada'
  return status
}

export function today(): string {
  return new Date().toISOString().slice(0, 10)
}

export function addDays(date: string, days: number): string {
  const value = new Date(`${date}T12:00:00`)
  value.setDate(value.getDate() + days)
  return value.toISOString().slice(0, 10)
}
