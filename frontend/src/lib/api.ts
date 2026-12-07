/** Cliente HTTP de GooMaps y tipos compartidos por las pantallas. */

const API_BASE = import.meta.env.VITE_API_BASE_URL ?? '/api/v1'
const TOKEN_KEY = 'goomaps.token'
const USER_KEY = 'goomaps.user'

export type Role = 'admin' | 'gestor' | 'cliente'

export interface User {
  id: string
  name: string
  email: string
  role: Role
  active: boolean
  client_id: string | null
  client?: { id: string; name: string } | null
}

export interface Client {
  id: string
  name: string
  tax_id?: string | null
  contact_name?: string | null
  email?: string | null
  phone?: string | null
  notes?: string | null
  active: boolean
}

export interface ProjectTotals {
  planned_total_cents: number
  actual_base_cost_cents: number
  total_minutes: number
  total_hours: string
  time_entries: number
}

export interface Project {
  id: string
  code: string
  name: string
  description: string | null
  base_currency: string
  start_date: string
  end_date: string
  status: 'active' | 'closed'
  client?: { id: string; name: string } | null
  manager?: { id: string; name: string } | null
  totals: ProjectTotals
  financial?: FinancialSummary
  technologies?: Array<{ id: string; name: string; version?: string | null }>
  created_at?: string
  updated_at?: string
  client_id?: string
  manager_id?: string
  show_rates_to_client?: boolean
  budget?: Budget | null
  budget_lines?: BudgetLine[]
  extras?: BudgetExtra[]
  team?: TeamMember[]
  time_entries?: TimeEntry[]
}

export interface BudgetLine {
  role_id: string
  role_code: string
  role_name: string
  hours: number
  rate_cents: number
  rate_currency: string
  rate_effective_from: string
  amount_cents: number
}

export interface BudgetExtra {
  code: string
  name: string
  percent: number
  type: 'necesario' | 'opcional'
  applies_to: 'costo_base' | 'base_mas_extras'
  active: boolean
  amount_cents?: number
}

export interface Budget {
  base_cost_cents: number
  extras: BudgetExtra[]
  extras_cents: number
  subtotal_cents: number
  tax_cents: number
  total_cents: number
  total_without_optional_cents: number
  currency: string
  calculated_at?: string
}

export interface ProjectExtras {
  currency: string
  base_cost_cents: number
  base_cost: string
  extras: BudgetExtra[]
  extras_cents: number
  subtotal_cents: number
  tax_cents: number
  total_cents: number
  total_without_optional_cents: number
}

export interface FinancialSummary {
  base_currency: string
  display_currency: string
  planned_total_cents: number
  planned_total: string
  applied_advances_cents: number
  applied_advances: string
  issued_invoices_cents: number
  issued_invoices: string
  expenses_cents: number
  expenses: string
  billable_balance_cents: number
  billable_balance: string
  balance_status: 'a_favor' | 'saldo_cero' | 'por_pagar'
  fx: { date: string; source: string; rates: Record<string, string> }
  base_totals: Record<string, number>
}

export interface TeamMember {
  id: string
  name: string
  email?: string | null
  role?: { id: string; code: string; name: string }
  role_id: string
  active: boolean
  notes?: string | null
}

export interface TimeEntry {
  id: string
  work_date: string
  hours: string
  minutes: number
  rate_cents: number
  amount_cents: number
  description?: string | null
  team_member?: { id: string; name: string }
  role?: { id: string; name: string }
  display?: { currency: string; amount_cents: number; amount: string }
}

export interface Advance {
  id: string
  concept: string
  reference?: string | null
  amount: string
  amount_cents: number
  currency: string
  base_amount: string
  base_currency: string
  movement_date: string
  display?: { currency: string; amount_cents: number; amount: string }
  fx?: { rate: string | null; date: string; source: string }
  applied_cents: number
}

export interface Invoice {
  id: string
  folio: string
  concept: string
  status: 'emitida' | 'cancelada'
  amount: string
  amount_cents: number
  currency: string
  movement_date: string
  display?: { currency: string; amount_cents: number; amount: string }
  fx?: { rate: string | null; date: string; source: string }
  cancellation_reason?: string | null
  cancelled_at?: string | null
}

export interface Expense {
  id: string
  concept: string
  category: string
  supplier?: string | null
  amount: string
  amount_cents: number
  currency: string
  movement_date: string
  display?: { currency: string; amount_cents: number; amount: string }
  fx?: { rate: string | null; date: string; source: string }
}

export interface MoneyMapNode {
  id: string
  name: string
  column: number
  kind: 'client' | 'project' | 'person' | 'people' | 'tool' | 'tax' | 'extra' | 'reserve'
  amount_cents: number
  amount: string
  currency: string
  minutes: number | null
  hours: string | null
  rate_cents: number | null
  rate: string | null
  meta: Record<string, unknown>
}

export interface MoneyMapLink {
  source: string
  target: string
  value_cents: number
  value: string
}

export interface MoneyMap {
  project: {
    id: string
    code: string
    name: string
    base_currency: string
    display_currency: string
    show_rates_to_client: boolean
    client: { id: string; name: string } | null
    manager: { id: string; name: string } | null
  }
  columns: Array<{ key: string; label: string }>
  can_see_rates: boolean
  fx: { date: string; source: string; rates: Record<string, string> }
  totals: {
    total_cents: number
    total: string
    budget_total_cents: number
    budget_total: string
    people_cents: number
    people: string
    tools_cents: number
    tools: string
    taxes_cents: number
    taxes: string
    extras_cents: number
    extras: string
    reserve_cents: number
    reserve: string
    hours: string
    currency: string
    destination_count: number
  }
  nodes: MoneyMapNode[]
  links: MoneyMapLink[]
}

export interface PortalMovement {
  id: string
  concept: string
  reference?: string | null
  folio?: string
  status?: string
  amount: string
  amount_cents: number
  currency: string
  movement_date: string
  display: { currency: string; amount_cents: number; amount: string }
  category?: string
  category_label?: string
  supplier?: string | null
  cancellation_reason?: string | null
  cancelled_at?: string | null
}

export interface PortalData {
  project: {
    id: string
    code: string
    name: string
    description: string | null
    base_currency: string
    display_currency: string
    start_date: string
    end_date: string
    status: 'active' | 'closed'
    show_rates_to_client: boolean
    client: { id: string; name: string } | null
    manager: { id: string; name: string } | null
  }
  can_see_rates: boolean
  fx: { date: string; source: string; rates: Record<string, string> }
  financial: FinancialSummary
  money_map: MoneyMap
  advances: PortalMovement[]
  invoices: PortalMovement[]
  expenses: PortalMovement[]
  extras: BudgetExtra[]
  team: MoneyMapNode[]
  generated_at: string
  shared?: { label: string | null; expires_at: string | null; created_at: string | null }
}

export interface ShareLink {
  id: string
  label?: string | null
  token_prefix: string
  expires_at?: string | null
  revoked_at?: string | null
  is_active: boolean
  created_by?: { id: string; name: string } | null
  created_at?: string
}

export interface RoleItem {
  id: string
  code: string
  name: string
}

export interface AuditEntry {
  id: string
  user: { id: string; name: string; email: string } | null
  action: string
  action_label: string
  auditable: { type: string; id: string; label: string | null }
  summary: string
  amount: string | null
  currency: string | null
  base_amount: string | null
  base_currency: string | null
  movement_date: string | null
  fx: { rate: string | null; date: string | null; source: string | null }
  before: Record<string, unknown> | null
  after: Record<string, unknown> | null
  created_at: string
}

export class ApiError extends Error {
  status: number
  errors: Record<string, string[]>

  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
  }
}

interface RequestOptions {
  method?: string
  body?: unknown
  signal?: AbortSignal
  auth?: boolean
}

export function getToken(): string | null {
  return localStorage.getItem(TOKEN_KEY)
}

export function getStoredUser(): User | null {
  const raw = localStorage.getItem(USER_KEY)
  if (!raw) return null
  try {
    return JSON.parse(raw) as User
  } catch {
    return null
  }
}

export function storeSession(token: string, user: User): void {
  localStorage.setItem(TOKEN_KEY, token)
  localStorage.setItem(USER_KEY, JSON.stringify(user))
}

export function clearSession(): void {
  localStorage.removeItem(TOKEN_KEY)
  localStorage.removeItem(USER_KEY)
}

async function request<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' }
  const token = getToken()

  if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json'
  }

  if (token && options.auth !== false) {
    headers.Authorization = `Bearer ${token}`
  }

  const response = await fetch(`${API_BASE}${path}`, {
    method: options.method ?? 'GET',
    headers,
    body: options.body === undefined ? undefined : JSON.stringify(options.body),
    signal: options.signal,
  })

  if (response.status === 204) {
    return undefined as T
  }

  const body = (await response.json().catch(() => null)) as
    | (T & { message?: string; errors?: Record<string, string[]> })
    | null

  if (!response.ok) {
    const message = body?.message ?? `La API respondió HTTP ${response.status}.`
    throw new ApiError(response.status, message, body?.errors ?? {})
  }

  return body as T
}

export const api = {
  get<T>(path: string, signal?: AbortSignal): Promise<T> {
    return request<T>(path, { signal })
  },
  post<T>(path: string, body?: unknown): Promise<T> {
    return request<T>(path, { method: 'POST', body })
  },
  put<T>(path: string, body?: unknown): Promise<T> {
    return request<T>(path, { method: 'PUT', body })
  },
  delete<T = void>(path: string): Promise<T> {
    return request<T>(path, { method: 'DELETE' })
  },
  async download(path: string, fallbackName: string): Promise<void> {
    const token = getToken()
    const response = await fetch(`${API_BASE}${path}`, {
      headers: {
        Accept: '*/*',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
    })

    if (!response.ok) {
      const body = (await response.json().catch(() => null)) as { message?: string } | null
      throw new ApiError(response.status, body?.message ?? 'No fue posible generar el reporte.')
    }

    const blob = await response.blob()
    const disposition = response.headers.get('content-disposition') ?? ''
    const match = /filename=([^;]+)/i.exec(disposition)
    const name = match?.[1]?.replace(/"/g, '').trim() || fallbackName
    const url = URL.createObjectURL(blob)
    const anchor = document.createElement('a')
    anchor.href = url
    anchor.download = name
    document.body.appendChild(anchor)
    anchor.click()
    anchor.remove()
    URL.revokeObjectURL(url)
  },
}

export function firstError(error: unknown): string {
  if (error instanceof ApiError) {
    const first = Object.values(error.errors)[0]?.[0]
    return first ?? error.message
  }

  return error instanceof Error ? error.message : 'Ocurrió un error inesperado.'
}
