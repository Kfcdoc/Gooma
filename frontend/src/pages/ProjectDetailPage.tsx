import { useCallback, useEffect, useState, type FormEvent } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { MoneyMap } from '../components/MoneyMap'
import { PortalView } from '../components/PortalView'
import {
  api,
  firstError,
  type Advance,
  type BudgetExtra,
  type Expense,
  type FinancialSummary,
  type Invoice,
  type MoneyMap as MoneyMapData,
  type PortalData,
  type Project,
  type ProjectExtras,
  type RoleItem,
  type ShareLink,
  type TeamMember,
  type TimeEntry,
} from '../lib/api'
import { DEFAULT_EXTRAS, computeBudget } from '../lib/budget'
import {
  formatCents,
  formatCentsAmount,
  formatDate,
  formatHours,
  formatMoney,
  statusLabel,
  today,
} from '../lib/format'

const EXPENSE_CATEGORIES = [
  ['herramientas', 'Herramientas'],
  ['infraestructura', 'Infraestructura'],
  ['licencias', 'Licencias'],
  ['honorarios', 'Honorarios'],
  ['otros', 'Otros'],
] as const

interface TeamForm {
  name: string
  role_id: string
  email: string
}

interface HoursForm {
  team_member_id: string
  work_date: string
  hours: string
  description: string
}

interface MovementForm {
  concept: string
  reference: string
  amount: string
  currency: string
  movement_date: string
  category: string
  supplier: string
}

const emptyMovement = (): MovementForm => ({
  concept: '',
  reference: '',
  amount: '',
  currency: 'MXN',
  movement_date: today(),
  category: 'herramientas',
  supplier: '',
})

export function ProjectDetailPage() {
  const { id } = useParams()
  const { user } = useAuth()
  const isClient = user?.role === 'cliente'

  const [currency, setCurrency] = useState('MXN')
  const [project, setProject] = useState<Project | null>(null)
  const [portal, setPortal] = useState<PortalData | null>(null)
  const [summary, setSummary] = useState<FinancialSummary | null>(null)
  const [map, setMap] = useState<MoneyMapData | null>(null)
  const [team, setTeam] = useState<TeamMember[]>([])
  const [hours, setHours] = useState<TimeEntry[]>([])
  const [advances, setAdvances] = useState<Advance[]>([])
  const [invoices, setInvoices] = useState<Invoice[]>([])
  const [expenses, setExpenses] = useState<Expense[]>([])
  const [extrasData, setExtrasData] = useState<ProjectExtras | null>(null)
  const [shareLinks, setShareLinks] = useState<ShareLink[]>([])
  const [roles, setRoles] = useState<RoleItem[]>([])

  const [extraBase, setExtraBase] = useState('0.00')
  const [extraDraft, setExtraDraft] = useState<BudgetExtra[]>(DEFAULT_EXTRAS)

  const [teamForm, setTeamForm] = useState<TeamForm>({ name: '', role_id: '', email: '' })
  const [hoursForm, setHoursForm] = useState<HoursForm>({
    team_member_id: '',
    work_date: today(),
    hours: '1',
    description: '',
  })
  const [advanceForm, setAdvanceForm] = useState<MovementForm>(emptyMovement)
  const [invoiceForm, setInvoiceForm] = useState<MovementForm>(emptyMovement)
  const [expenseForm, setExpenseForm] = useState<MovementForm>(emptyMovement)
  const [shareLabel, setShareLabel] = useState('')
  const [shareExpiry, setShareExpiry] = useState('')
  const [createdShare, setCreatedShare] = useState<{ token: string; url: string } | null>(null)

  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [notice, setNotice] = useState<string | null>(null)

  const loadAll = useCallback(
    async (silent = false) => {
      if (!id) return
      if (!silent) setLoading(true)
      setError(null)

      try {
        if (isClient) {
          const response = await api.get<{ data: PortalData }>(`/projects/${id}/portal?currency=${currency}`)
          setPortal(response.data)
          return
        }

        const [
          projectResponse,
          summaryResponse,
          mapResponse,
          teamResponse,
          hoursResponse,
          advancesResponse,
          invoicesResponse,
          expensesResponse,
          extrasResponse,
          sharesResponse,
        ] = await Promise.all([
          api.get<{ data: Project }>(`/projects/${id}`),
          api.get<{ data: FinancialSummary }>(`/projects/${id}/summary?currency=${currency}`),
          api.get<{ data: MoneyMapData }>(`/projects/${id}/money-map?currency=${currency}`),
          api.get<{ data: TeamMember[] }>(`/projects/${id}/team`),
          api.get<{ data: TimeEntry[] }>(`/projects/${id}/hours?currency=${currency}`),
          api.get<{ data: Advance[] }>(`/projects/${id}/advances?currency=${currency}`),
          api.get<{ data: Invoice[] }>(`/projects/${id}/invoices?currency=${currency}`),
          api.get<{ data: Expense[] }>(`/projects/${id}/expenses?currency=${currency}`),
          api.get<{ data: ProjectExtras }>(`/projects/${id}/extras`),
          api.get<{ data: ShareLink[] }>(`/projects/${id}/share-links`),
        ])

        setProject(projectResponse.data)
        setSummary(summaryResponse.data)
        setMap(mapResponse.data)
        setTeam(teamResponse.data)
        setHours(hoursResponse.data)
        setAdvances(advancesResponse.data)
        setInvoices(invoicesResponse.data)
        setExpenses(expensesResponse.data)
        setExtrasData(extrasResponse.data)
        setShareLinks(sharesResponse.data)

        setExtraBase(extrasResponse.data.base_cost ?? '0.00')
        setExtraDraft(
          extrasResponse.data.extras.length > 0
            ? extrasResponse.data.extras
            : DEFAULT_EXTRAS,
        )

        if (teamResponse.data.length > 0) {
          setHoursForm((current) => ({
            ...current,
            team_member_id: current.team_member_id || teamResponse.data[0].id,
          }))
        }
      } catch (caught) {
        setError(firstError(caught))
      } finally {
        if (!silent) setLoading(false)
      }
    },
    [id, isClient, currency],
  )

  useEffect(() => {
    void loadAll()
  }, [loadAll])

  useEffect(() => {
    if (isClient) return
    api
      .get<{ data: RoleItem[] }>('/roles')
      .then((response) => {
        setRoles(response.data)
        setTeamForm((current) => ({ ...current, role_id: current.role_id || response.data[0]?.id || '' }))
      })
      .catch(() => undefined)
  }, [isClient])

  async function run(label: string, action: () => Promise<unknown>, success: string) {
    setBusy(label)
    setError(null)
    setNotice(null)

    try {
      await action()
      await loadAll(true)
      setNotice(success)
    } catch (caught) {
      setError(firstError(caught))
    } finally {
      setBusy(null)
    }
  }

  const budget = computeBudget(extraBase, extraDraft)

  if (loading && !project && !portal) {
    return <p className="muted">Cargando proyecto…</p>
  }

  if (isClient) {
    if (!portal) {
      return (
        <div className="page-stack">
          {error && <p className="alert alert-error">{error}</p>}
          <Link className="btn btn-ghost" to="/projects">Volver a proyectos</Link>
        </div>
      )
    }

    return (
      <div className="page-stack">
        <div className="detail-toolbar">
          <Link className="btn btn-ghost btn-small" to="/projects">← Proyectos</Link>
        </div>
        <PortalView
          data={portal}
          currency={currency}
          onCurrencyChange={setCurrency}
        />
      </div>
    )
  }

  if (!project || !summary || !map || !extrasData) {
    return (
      <div className="page-stack">
        {error && <p className="alert alert-error">{error}</p>}
        <Link className="btn btn-ghost" to="/projects">Volver a proyectos</Link>
      </div>
    )
  }

  async function toggleRates() {
    if (!id || !project) return
    await run(
      'rates',
      () => api.put(`/projects/${id}`, { show_rates_to_client: !project.show_rates_to_client }),
      'Visibilidad de tarifas actualizada.',
    )
  }

  async function saveExtras(event: FormEvent) {
    event.preventDefault()
    if (!id) return

    await run(
      'extras',
      () =>
        api.put(`/projects/${id}/extras`, {
          base_cost: extraBase || '0.00',
          extras: extraDraft.map((extra) => ({
            code: extra.code,
            name: extra.name,
            percent: extra.percent,
            type: extra.type,
            applies_to: extra.applies_to,
            active: extra.type === 'necesario' ? true : extra.active,
          })),
        }),
      'Presupuesto y extras recalculados.',
    )
  }

  async function addTeam(event: FormEvent) {
    event.preventDefault()
    if (!id) return

    await run(
      'team',
      () => api.post(`/projects/${id}/team`, teamForm),
      'Persona agregada al equipo.',
    )
    setTeamForm((current) => ({ ...current, name: '', email: '' }))
  }

  async function addHours(event: FormEvent) {
    event.preventDefault()
    if (!id) return

    await run(
      'hours',
      () => api.post(`/projects/${id}/hours`, hoursForm),
      'Horas registradas.',
    )
    setHoursForm((current) => ({ ...current, hours: '1', description: '' }))
  }

  async function addAdvance(event: FormEvent) {
    event.preventDefault()
    if (!id) return

    await run(
      'advance',
      () =>
        api.post(`/projects/${id}/advances`, {
          concept: advanceForm.concept,
          reference: advanceForm.reference || null,
          amount: advanceForm.amount,
          currency: advanceForm.currency,
          movement_date: advanceForm.movement_date,
        }),
      'Anticipo registrado con su tipo de cambio.',
    )
    setAdvanceForm(emptyMovement())
  }

  async function addInvoice(event: FormEvent) {
    event.preventDefault()
    if (!id) return

    await run(
      'invoice',
      () =>
        api.post(`/projects/${id}/invoices`, {
          concept: invoiceForm.concept,
          amount: invoiceForm.amount,
          currency: invoiceForm.currency,
          movement_date: invoiceForm.movement_date,
        }),
      'Factura emitida.',
    )
    setInvoiceForm(emptyMovement())
  }

  async function addExpense(event: FormEvent) {
    event.preventDefault()
    if (!id) return

    await run(
      'expense',
      () =>
        api.post(`/projects/${id}/expenses`, {
          concept: expenseForm.concept,
          category: expenseForm.category,
          supplier: expenseForm.supplier || null,
          amount: expenseForm.amount,
          currency: expenseForm.currency,
          movement_date: expenseForm.movement_date,
        }),
      'Gasto registrado.',
    )
    setExpenseForm(emptyMovement())
  }

  async function cancelInvoice(invoice: Invoice) {
    if (!id) return
    const reason = window.prompt(`Motivo para cancelar ${invoice.folio}:`)
    if (!reason) return

    await run(
      'cancel',
      () => api.post(`/projects/${id}/invoices/${invoice.id}/cancel`, { reason }),
      'Factura cancelada con motivo.',
    )
  }

  async function removeTeam(member: TeamMember) {
    if (!id) return
    if (!window.confirm(`¿Eliminar a ${member.name} del equipo?`)) return
    await run('team-delete', () => api.delete(`/projects/${id}/team/${member.id}`), 'Persona eliminada.')
  }

  async function removeHours(entry: TimeEntry) {
    if (!id) return
    if (!window.confirm('¿Eliminar este registro de horas?')) return
    await run('hours-delete', () => api.delete(`/projects/${id}/hours/${entry.id}`), 'Horas eliminadas.')
  }

  async function createShare(event: FormEvent) {
    event.preventDefault()
    if (!id) return

    setBusy('share')
    setError(null)
    setNotice(null)

    try {
      const response = await api.post<{ token: string; url: string }>(`/projects/${id}/share-links`, {
        label: shareLabel || null,
        expires_at: shareExpiry || null,
      })
      setCreatedShare({ token: response.token, url: response.url })
      setShareLabel('')
      setShareExpiry('')
      await loadAll(true)
      setNotice('Enlace público creado. Cópialo ahora; no se volverá a mostrar completo.')
    } catch (caught) {
      setError(firstError(caught))
    } finally {
      setBusy(null)
    }
  }

  async function revokeShare(link: ShareLink) {
    if (!id) return
    if (!window.confirm('¿Revocar este enlace? El cliente dejará de poder consultarlo.')) return
    await run('share-revoke', () => api.delete(`/projects/${id}/share-links/${link.id}`), 'Enlace revocado.')
  }

  const balanceLabel =
    summary.balance_status === 'a_favor'
      ? 'Saldo a favor'
      : summary.balance_status === 'saldo_cero'
        ? 'Sin saldo pendiente'
        : 'Saldo por pagar'

  return (
    <div className="page-stack">
      <div className="detail-toolbar">
        <Link className="btn btn-ghost btn-small" to="/projects">← Proyectos</Link>
        <div className="toolbar-actions">
          <Link className="btn btn-small" to={`/projects/${project.id}/reports`}>Reportes y bitácora</Link>
          <Link className="btn btn-small" to={`/projects/${project.id}/edit`}>Editar proyecto</Link>
        </div>
      </div>

      <header className="detail-hero">
        <div>
          <p className="eyebrow">{project.code}</p>
          <h1>{project.name}</h1>
          <p className="lede">
            {project.client?.name ?? 'Sin cliente'} · Gestor: {project.manager?.name ?? '—'}
            {' · '}
            {formatDate(project.start_date)} — {formatDate(project.end_date)}
          </p>
          <div className="hero-meta">
            <span className={`status ${project.status === 'closed' ? 'is-bad' : 'is-good'}`}>
              {statusLabel(project.status)}
            </span>
            <button className={`toggle-chip ${project.show_rates_to_client ? 'is-on' : ''}`} onClick={toggleRates}>
              {project.show_rates_to_client ? 'Tarifas visibles al cliente' : 'Tarifas ocultas al cliente'}
            </button>
          </div>
        </div>
      </header>

      {error && <p className="alert alert-error">{error}</p>}
      {notice && <p className="alert alert-ok">{notice}</p>}

      <section className="stats" aria-label="Resumen financiero">
        <article className="stat">
          <span className="stat-label">Costo base</span>
          <strong>
            <span className="stat-currency">{extrasData.currency}</span>
            {formatCentsAmount(extrasData.base_cost_cents)}
          </strong>
          <small>Presupuesto sin extras</small>
        </article>
        <article className="stat">
          <span className="stat-label">Extras</span>
          <strong>
            <span className="stat-currency">{extrasData.currency}</span>
            {formatCentsAmount(extrasData.extras_cents)}
          </strong>
          <small>Imprevistos, margen y riesgo</small>
        </article>
        <article className="stat">
          <span className="stat-label">IVA</span>
          <strong>
            <span className="stat-currency">{extrasData.currency}</span>
            {formatCentsAmount(extrasData.tax_cents)}
          </strong>
          <small>Impuestos del presupuesto</small>
        </article>
        <article className="stat is-total">
          <span className="stat-label">Total</span>
          <strong>
            <span className="stat-currency">{extrasData.currency}</span>
            {formatCentsAmount(extrasData.total_cents)}
          </strong>
          <small>Presupuesto vigente</small>
        </article>
        <article className="stat">
          <span className="stat-label">Facturado</span>
          <strong>
            <span className="stat-currency">{summary.display_currency}</span>
            {formatCentsAmount(summary.issued_invoices_cents)}
          </strong>
          <small>Solo facturas emitidas</small>
        </article>
        <article className={`stat stat-balance ${summary.balance_status}`}>
          <span className="stat-label">{balanceLabel}</span>
          <strong>
            <span className="stat-currency">{summary.display_currency}</span>
            {formatCentsAmount(summary.billable_balance_cents)}
          </strong>
          <small>Gastos: {formatMoney(summary.expenses, summary.display_currency)}</small>
        </article>
      </section>

      <section className="panel map-panel" id="mapa-dinero">
        <div className="panel-heading">
          <div>
            <p className="card-eyebrow">RN-22 / RN-23</p>
            <h2>Mapa del Dinero</h2>
          </div>
          <div className="map-controls">
            <div className="map-totals">
              <span>{formatMoney(map.totals.total, map.totals.currency)}</span>
              <small>
                Personas {formatMoney(map.totals.people, map.totals.currency)} ·
                Herramientas {formatMoney(map.totals.tools, map.totals.currency)} ·
                Impuestos {formatMoney(map.totals.taxes, map.totals.currency)}
              </small>
            </div>
            <label className="currency-picker">
              <span>Divisa</span>
              <select value={currency} onChange={(event) => setCurrency(event.target.value)}>
                {['MXN', 'USD', 'EUR'].map((code) => (
                  <option key={code} value={code}>{code}</option>
                ))}
              </select>
            </label>
          </div>
        </div>
        <MoneyMap data={map} />
      </section>

      <div className="detail-grid">
        <section className="panel extras-panel">
          <div className="panel-heading">
            <div>
              <p className="card-eyebrow">CU-10</p>
              <h3>Presupuesto y extras</h3>
            </div>
            <span className="pill">{formatCents(budget.totalCents, extrasData.currency)}</span>
          </div>

          <form onSubmit={saveExtras} className="stack-form">
            <label className="field">
              <span>Costo base</span>
              <input
                inputMode="decimal"
                value={extraBase}
                onChange={(event) => setExtraBase(event.target.value)}
              />
            </label>

            <div className="extra-editor">
              {budget.lines.map((extra, index) => (
                <div className={`extra-row ${extra.active ? '' : 'is-off'}`} key={extra.code}>
                  <label className="check-inline">
                    <input
                      type="checkbox"
                      checked={extra.type === 'necesario' ? true : extra.active}
                      disabled={extra.type === 'necesario'}
                      onChange={(event) => {
                        const updated = [...extraDraft]
                        updated[index] = { ...updated[index], active: event.target.checked }
                        setExtraDraft(updated)
                      }}
                    />
                    <span>{extra.name}</span>
                  </label>
                  <div className="extra-controls">
                    <input
                      type="number"
                      min={0}
                      max={100}
                      value={extra.percent}
                      onChange={(event) => {
                        const updated = [...extraDraft]
                        updated[index] = { ...updated[index], percent: Number(event.target.value) }
                        setExtraDraft(updated)
                      }}
                    />
                    <span>%</span>
                  </div>
                  <strong>{formatCents(extra.amount_cents, extrasData.currency)}</strong>
                  <small>{extra.type === 'necesario' ? 'Necesario' : 'Opcional'}</small>
                </div>
              ))}
            </div>

            <dl className="totals-list">
              <div><dt>Subtotal</dt><dd>{formatCents(budget.subtotalCents, extrasData.currency)}</dd></div>
              <div><dt>IVA</dt><dd>{formatCents(budget.taxCents, extrasData.currency)}</dd></div>
              <div className="is-total"><dt>Total</dt><dd>{formatCents(budget.totalCents, extrasData.currency)}</dd></div>
              <div><dt>Sin riesgo opcional</dt><dd>{formatCents(budget.totalWithoutOptionalCents, extrasData.currency)}</dd></div>
            </dl>

            <button className="btn btn-gold" type="submit" disabled={busy === 'extras'}>
              {busy === 'extras' ? 'Guardando…' : 'Guardar presupuesto'}
            </button>
          </form>
        </section>

        <section className="panel">
          <div className="panel-heading">
            <h3>Equipo</h3>
            <span className="pill">{team.length}</span>
          </div>
          <form className="compact-form" onSubmit={addTeam}>
            <input
              placeholder="Nombre"
              value={teamForm.name}
              onChange={(event) => setTeamForm({ ...teamForm, name: event.target.value })}
              required
            />
            <select
              value={teamForm.role_id}
              onChange={(event) => setTeamForm({ ...teamForm, role_id: event.target.value })}
              required
            >
              <option value="">Rol</option>
              {roles.map((role) => (
                <option key={role.id} value={role.id}>{role.name}</option>
              ))}
            </select>
            <input
              type="email"
              placeholder="Correo (opcional)"
              value={teamForm.email}
              onChange={(event) => setTeamForm({ ...teamForm, email: event.target.value })}
            />
            <button className="btn btn-small" type="submit" disabled={busy === 'team'}>Agregar</button>
          </form>

          <div className="list">
            {team.length === 0 && <p className="muted">Aún no hay personas asignadas.</p>}
            {team.map((member) => (
              <div className="list-row" key={member.id}>
                <div>
                  <strong>{member.name}</strong>
                  <span>{member.role?.name ?? 'Sin rol'}{member.email ? ` · ${member.email}` : ''}</span>
                </div>
                <button className="icon-button" onClick={() => removeTeam(member)} title="Eliminar persona">×</button>
              </div>
            ))}
          </div>
        </section>

        <section className="panel">
          <div className="panel-heading">
            <h3>Horas</h3>
            <span className="pill">{formatHours(project.totals.total_hours)}</span>
          </div>
          <form className="compact-form" onSubmit={addHours}>
            <select
              value={hoursForm.team_member_id}
              onChange={(event) => setHoursForm({ ...hoursForm, team_member_id: event.target.value })}
              required
            >
              <option value="">Persona</option>
              {team.map((member) => (
                <option key={member.id} value={member.id}>{member.name}</option>
              ))}
            </select>
            <input
              type="date"
              value={hoursForm.work_date}
              onChange={(event) => setHoursForm({ ...hoursForm, work_date: event.target.value })}
              required
            />
            <input
              type="number"
              min={0.25}
              max={24}
              step={0.25}
              value={hoursForm.hours}
              onChange={(event) => setHoursForm({ ...hoursForm, hours: event.target.value })}
              required
            />
            <input
              placeholder="Descripción"
              value={hoursForm.description}
              onChange={(event) => setHoursForm({ ...hoursForm, description: event.target.value })}
            />
            <button className="btn btn-small" type="submit" disabled={busy === 'hours' || team.length === 0}>
              Registrar
            </button>
          </form>

          <div className="list">
            {hours.length === 0 && <p className="muted">Sin horas registradas.</p>}
            {hours.map((entry) => (
              <div className="list-row" key={entry.id}>
                <div>
                  <strong>{entry.team_member?.name ?? 'Persona'} · {formatHours(entry.hours)}</strong>
                  <span>{formatDate(entry.work_date)} · {entry.description || entry.role?.name || 'Sin descripción'}</span>
                </div>
                <div className="row-end">
                  <span>{formatCents(entry.amount_cents, project.base_currency)}</span>
                  <button className="icon-button" onClick={() => removeHours(entry)} title="Eliminar horas">×</button>
                </div>
              </div>
            ))}
          </div>
        </section>

        <section className="panel">
          <div className="panel-heading">
            <h3>Anticipos</h3>
            <span className="pill">{advances.length}</span>
          </div>
          <form className="compact-form" onSubmit={addAdvance}>
            <input
              placeholder="Concepto"
              value={advanceForm.concept}
              onChange={(event) => setAdvanceForm({ ...advanceForm, concept: event.target.value })}
              required
            />
            <input
              placeholder="Referencia"
              value={advanceForm.reference}
              onChange={(event) => setAdvanceForm({ ...advanceForm, reference: event.target.value })}
            />
            <input
              placeholder="Monto"
              inputMode="decimal"
              value={advanceForm.amount}
              onChange={(event) => setAdvanceForm({ ...advanceForm, amount: event.target.value })}
              required
            />
            <select
              value={advanceForm.currency}
              onChange={(event) => setAdvanceForm({ ...advanceForm, currency: event.target.value })}
            >
              {['MXN', 'USD', 'EUR'].map((code) => <option key={code} value={code}>{code}</option>)}
            </select>
            <input
              type="date"
              value={advanceForm.movement_date}
              onChange={(event) => setAdvanceForm({ ...advanceForm, movement_date: event.target.value })}
              required
            />
            <button className="btn btn-small" type="submit" disabled={busy === 'advance'}>Registrar</button>
          </form>

          <div className="list">
            {advances.length === 0 && <p className="muted">Sin anticipos registrados.</p>}
            {advances.map((advance) => (
              <div className="list-row" key={advance.id}>
                <div>
                  <strong>{advance.concept}</strong>
                  <span>{formatDate(advance.movement_date)}{advance.reference ? ` · ${advance.reference}` : ''}</span>
                </div>
                <div className="row-end">
                  <span>{formatMoney(advance.amount, advance.currency)}</span>
                  {advance.display && <small>{formatMoney(advance.display.amount, advance.display.currency)}</small>}
                </div>
              </div>
            ))}
          </div>
        </section>

        <section className="panel">
          <div className="panel-heading">
            <h3>Facturas</h3>
            <span className="pill">{invoices.length}</span>
          </div>
          <form className="compact-form" onSubmit={addInvoice}>
            <input
              placeholder="Concepto"
              value={invoiceForm.concept}
              onChange={(event) => setInvoiceForm({ ...invoiceForm, concept: event.target.value })}
              required
            />
            <input
              placeholder="Monto"
              inputMode="decimal"
              value={invoiceForm.amount}
              onChange={(event) => setInvoiceForm({ ...invoiceForm, amount: event.target.value })}
              required
            />
            <select
              value={invoiceForm.currency}
              onChange={(event) => setInvoiceForm({ ...invoiceForm, currency: event.target.value })}
            >
              {['MXN', 'USD', 'EUR'].map((code) => <option key={code} value={code}>{code}</option>)}
            </select>
            <input
              type="date"
              value={invoiceForm.movement_date}
              onChange={(event) => setInvoiceForm({ ...invoiceForm, movement_date: event.target.value })}
              required
            />
            <button className="btn btn-small" type="submit" disabled={busy === 'invoice'}>Emitir</button>
          </form>

          <div className="list">
            {invoices.length === 0 && <p className="muted">Sin facturas registradas.</p>}
            {invoices.map((invoice) => (
              <div className="list-row" key={invoice.id}>
                <div>
                  <strong>{invoice.folio} · {invoice.concept}</strong>
                  <span>
                    {formatDate(invoice.movement_date)} · {statusLabel(invoice.status)}
                    {invoice.cancellation_reason ? ` · ${invoice.cancellation_reason}` : ''}
                  </span>
                </div>
                <div className="row-end">
                  <span>{formatMoney(invoice.amount, invoice.currency)}</span>
                  {invoice.status === 'emitida' && (
                    <button className="btn btn-ghost btn-small" onClick={() => cancelInvoice(invoice)}>
                      Cancelar
                    </button>
                  )}
                </div>
              </div>
            ))}
          </div>
        </section>

        <section className="panel">
          <div className="panel-heading">
            <h3>Gastos</h3>
            <span className="pill">{expenses.length}</span>
          </div>
          <form className="compact-form" onSubmit={addExpense}>
            <input
              placeholder="Concepto"
              value={expenseForm.concept}
              onChange={(event) => setExpenseForm({ ...expenseForm, concept: event.target.value })}
              required
            />
            <select
              value={expenseForm.category}
              onChange={(event) => setExpenseForm({ ...expenseForm, category: event.target.value })}
            >
              {EXPENSE_CATEGORIES.map(([value, label]) => (
                <option key={value} value={value}>{label}</option>
              ))}
            </select>
            <input
              placeholder="Proveedor"
              value={expenseForm.supplier}
              onChange={(event) => setExpenseForm({ ...expenseForm, supplier: event.target.value })}
            />
            <input
              placeholder="Monto"
              inputMode="decimal"
              value={expenseForm.amount}
              onChange={(event) => setExpenseForm({ ...expenseForm, amount: event.target.value })}
              required
            />
            <select
              value={expenseForm.currency}
              onChange={(event) => setExpenseForm({ ...expenseForm, currency: event.target.value })}
            >
              {['MXN', 'USD', 'EUR'].map((code) => <option key={code} value={code}>{code}</option>)}
            </select>
            <input
              type="date"
              value={expenseForm.movement_date}
              onChange={(event) => setExpenseForm({ ...expenseForm, movement_date: event.target.value })}
              required
            />
            <button className="btn btn-small" type="submit" disabled={busy === 'expense'}>Registrar</button>
          </form>

          <div className="list">
            {expenses.length === 0 && <p className="muted">Sin gastos registrados.</p>}
            {expenses.map((expense) => (
              <div className="list-row" key={expense.id}>
                <div>
                  <strong>{expense.concept}</strong>
                  <span>
                    {formatDate(expense.movement_date)} · {expense.category}
                    {expense.supplier ? ` · ${expense.supplier}` : ''}
                  </span>
                </div>
                <div className="row-end">
                  <span>{formatMoney(expense.amount, expense.currency)}</span>
                  {expense.display && <small>{formatMoney(expense.display.amount, expense.display.currency)}</small>}
                </div>
              </div>
            ))}
          </div>
        </section>

        <section className="panel share-panel" id="portal-cliente">
          <div className="panel-heading">
            <div>
              <p className="card-eyebrow">CU-15</p>
              <h3>Enlace de consulta</h3>
            </div>
            <span className="pill">{shareLinks.filter((link) => link.is_active).length} activos</span>
          </div>
          <p className="muted">
            Un enlace permite al cliente ver el portal sin iniciar sesión. Puedes revocarlo
            en cualquier momento; la bitácora y los movimientos no se alteran.
          </p>

          <form className="compact-form" onSubmit={createShare}>
            <input
              placeholder="Etiqueta (opcional)"
              value={shareLabel}
              onChange={(event) => setShareLabel(event.target.value)}
            />
            <input
              type="date"
              value={shareExpiry}
              onChange={(event) => setShareExpiry(event.target.value)}
              min={today()}
            />
            <button className="btn btn-small" type="submit" disabled={busy === 'share'}>
              Crear enlace
            </button>
          </form>

          {createdShare && (
            <div className="share-created">
              <span>Enlace creado (cópialo ahora):</span>
              <div className="copy-row">
                <input readOnly value={createdShare.url} onFocus={(event) => event.target.select()} />
                <button
                  className="btn btn-small"
                  type="button"
                  onClick={() => void navigator.clipboard.writeText(createdShare.url)}
                >
                  Copiar
                </button>
              </div>
              <a href={createdShare.url} target="_blank" rel="noreferrer">Abrir portal</a>
            </div>
          )}

          <div className="list">
            {shareLinks.length === 0 && <p className="muted">Aún no has creado enlaces.</p>}
            {shareLinks.map((link) => (
              <div className="list-row" key={link.id}>
                <div>
                  <strong>{link.label || 'Enlace sin etiqueta'}</strong>
                  <span>
                    {link.token_prefix}… · {link.is_active ? 'Activo' : 'Revocado'}
                    {link.expires_at ? ` · vence ${formatDate(link.expires_at)}` : ''}
                  </span>
                </div>
                {link.is_active && (
                  <button className="btn btn-ghost btn-small" onClick={() => revokeShare(link)}>
                    Revocar
                  </button>
                )}
              </div>
            ))}
          </div>
        </section>
      </div>
    </div>
  )
}
