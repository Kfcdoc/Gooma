import { useCallback, useEffect, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import { api, firstError, type AuditEntry, type Project } from '../lib/api'
import { formatDate, formatDateTime, formatMoney } from '../lib/format'
import { today } from '../lib/format'

const ACTION_OPTIONS = [
  ['', 'Todas las acciones'],
  ['advance.created', 'Anticipo registrado'],
  ['invoice.issued', 'Factura emitida'],
  ['invoice.cancelled', 'Factura cancelada'],
  ['expense.created', 'Gasto registrado'],
  ['extras.updated', 'Extras actualizados'],
] as const

interface Filters {
  from: string
  to: string
  action: string
}

const EMPTY_FILTERS: Filters = { from: '', to: '', action: '' }

export function ReportsPage() {
  const { id } = useParams()
  const { hash } = useLocation()
  const [project, setProject] = useState<Project | null>(null)
  const [entries, setEntries] = useState<AuditEntry[]>([])
  const [filters, setFilters] = useState<Filters>(EMPTY_FILTERS)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [downloading, setDownloading] = useState<'pdf' | 'excel' | null>(null)

  const load = useCallback(async () => {
    if (!id) return
    setLoading(true)
    setError(null)

    const params = new URLSearchParams({ limit: '300' })
    if (filters.from) params.set('from', filters.from)
    if (filters.to) params.set('to', filters.to)
    if (filters.action) params.set('action', filters.action)

    try {
      const [projectResponse, auditResponse] = await Promise.all([
        api.get<{ data: Project }>(`/projects/${id}`),
        api.get<{ data: AuditEntry[] }>(`/projects/${id}/audit?${params.toString()}`),
      ])
      setProject(projectResponse.data)
      setEntries(auditResponse.data)
    } catch (caught) {
      setError(firstError(caught))
    } finally {
      setLoading(false)
    }
  }, [id, filters])

  useEffect(() => {
    void load()
  }, [load])

  useEffect(() => {
    if (hash !== '#bitacora') return
    document.getElementById('bitacora')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }, [hash, loading])

  async function download(format: 'pdf' | 'excel') {
    if (!id) return
    setDownloading(format)
    setError(null)

    const params = new URLSearchParams({ format })
    if (filters.from) params.set('from', filters.from)
    if (filters.to) params.set('to', filters.to)

    try {
      await api.download(
        `/projects/${id}/reports/audit?${params.toString()}`,
        `goomaps-auditoria.${format === 'excel' ? 'xlsx' : 'pdf'}`,
      )
    } catch (caught) {
      setError(firstError(caught))
    } finally {
      setDownloading(null)
    }
  }

  return (
    <div className="page-stack">
      <div className="detail-toolbar">
        <Link className="btn btn-ghost btn-small" to={`/projects/${id}`}>← Proyecto</Link>
        <div className="toolbar-actions">
          <button
            className="btn btn-small"
            type="button"
            onClick={() => void download('pdf')}
            disabled={downloading !== null}
          >
            {downloading === 'pdf' ? 'Generando…' : 'Descargar PDF'}
          </button>
          <button
            className="btn btn-small"
            type="button"
            onClick={() => void download('excel')}
            disabled={downloading !== null}
          >
            {downloading === 'excel' ? 'Generando…' : 'Descargar Excel'}
          </button>
        </div>
      </div>

      <header className="page-header">
        <div>
          <p className="eyebrow">RN-16 a RN-18</p>
          <h1>Bitácora y reportes</h1>
          <p className="lede">
            {project ? `${project.code} · ${project.name}` : 'Auditoría inmutable de movimientos'}
          </p>
        </div>
        <span className="pill">{entries.length} registros</span>
      </header>

      {error && <p className="alert alert-error">{error}</p>}

      <section className="panel">
        <form
          className="compact-form filter-form"
          onSubmit={(event) => {
            event.preventDefault()
            void load()
          }}
        >
          <label className="field-inline">
            <span>Desde</span>
            <input
              type="date"
              value={filters.from}
              max={filters.to || today()}
              onChange={(event) => setFilters({ ...filters, from: event.target.value })}
            />
          </label>
          <label className="field-inline">
            <span>Hasta</span>
            <input
              type="date"
              value={filters.to}
              min={filters.from || undefined}
              onChange={(event) => setFilters({ ...filters, to: event.target.value })}
            />
          </label>
          <label className="field-inline">
            <span>Acción</span>
            <select
              value={filters.action}
              onChange={(event) => setFilters({ ...filters, action: event.target.value })}
            >
              {ACTION_OPTIONS.map(([value, label]) => (
                <option key={value} value={value}>{label}</option>
              ))}
            </select>
          </label>
          <button className="btn btn-small" type="submit" disabled={loading}>
            {loading ? 'Filtrando…' : 'Aplicar filtros'}
          </button>
          <button
            className="btn btn-ghost btn-small"
            type="button"
            onClick={() => setFilters(EMPTY_FILTERS)}
          >
            Limpiar
          </button>
        </form>
      </section>

      <section className="panel" id="bitacora">
        <div className="panel-heading">
          <h3>Movimientos auditados</h3>
          <span className="muted">Los registros no se pueden editar ni eliminar.</span>
        </div>

        {loading ? (
          <p className="muted">Cargando bitácora…</p>
        ) : entries.length === 0 ? (
          <div className="empty-state">
            <h3>Sin registros en el periodo</h3>
            <p>Prueba con otro rango de fechas o registra un movimiento financiero.</p>
          </div>
        ) : (
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Fecha</th>
                  <th>Acción</th>
                  <th>Detalle</th>
                  <th>Importe</th>
                  <th>Base</th>
                  <th>Tipo de cambio</th>
                  <th>Usuario</th>
                </tr>
              </thead>
              <tbody>
                {entries.map((entry) => (
                  <tr key={entry.id}>
                    <td className="nowrap">{formatDateTime(entry.created_at)}</td>
                    <td>
                      <span
                        className={`chip chip-small ${
                          entry.action === 'invoice.cancelled'
                            ? 'is-bad'
                            : entry.action === 'invoice.issued'
                              ? 'is-good'
                              : ''
                        }`}
                      >
                        {entry.action_label}
                      </span>
                    </td>
                    <td>
                      <strong>{entry.summary}</strong>
                      {entry.auditable.label && (
                        <div className="muted">{entry.auditable.label}</div>
                      )}
                      {(entry.before || entry.after) && (
                        <details className="audit-details">
                          <summary>Ver cambios</summary>
                          <pre>{JSON.stringify({ before: entry.before, after: entry.after }, null, 2)}</pre>
                        </details>
                      )}
                    </td>
                    <td className="amount">
                      {entry.amount
                        ? formatMoney(entry.amount, entry.currency ?? 'MXN')
                        : '—'}
                    </td>
                    <td className="amount">
                      {entry.base_amount
                        ? formatMoney(entry.base_amount, entry.base_currency ?? project?.base_currency ?? 'MXN')
                        : '—'}
                    </td>
                    <td>
                      {entry.fx.rate
                        ? `${entry.fx.rate} · ${formatDate(entry.fx.date)}`
                        : '—'}
                      {entry.fx.source && <div className="muted">{entry.fx.source}</div>}
                    </td>
                    <td>
                      {entry.user?.name ?? 'Sistema'}
                      {entry.user?.email && <div className="muted">{entry.user.email}</div>}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      <footer className="portal-footer">
        <span>Reportes con divisa original y tipo de cambio congelado de cada movimiento.</span>
        <span>Generado desde GooMaps · Fase 7</span>
      </footer>
    </div>
  )
}
