import type { PortalData, PortalMovement } from '../lib/api'
import { formatCents, formatCentsAmount, formatDate, formatDateTime, formatHours, formatMoney, statusLabel } from '../lib/format'
import { MoneyMap } from './MoneyMap'

interface PortalViewProps {
  data: PortalData
  currency: string
  onCurrencyChange: (currency: string) => void
  publicView?: boolean
}

function MovementTable({
  title,
  rows,
  empty,
  showStatus = false,
}: {
  title: string
  rows: PortalMovement[]
  empty: string
  showStatus?: boolean
}) {
  return (
    <section className="panel">
      <div className="panel-heading">
        <h3>{title}</h3>
        <span className="pill">{rows.length}</span>
      </div>
      {rows.length === 0 ? (
        <p className="muted">{empty}</p>
      ) : (
        <div className="table-wrap">
          <table className="table">
            <thead>
              <tr>
                <th>Concepto</th>
                <th>Fecha</th>
                <th>Original</th>
                <th>En {rows[0]?.display.currency ?? ''}</th>
                {showStatus && <th>Estado</th>}
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td>
                    <strong>{row.folio ?? row.concept}</strong>
                    {row.folio && <div className="muted">{row.concept}</div>}
                    {row.reference && <div className="muted">Ref. {row.reference}</div>}
                    {row.category_label && <div className="muted">{row.category_label}</div>}
                  </td>
                  <td>{formatDate(row.movement_date)}</td>
                  <td>{formatMoney(row.amount, row.currency)}</td>
                  <td className="amount">{formatMoney(row.display.amount, row.display.currency)}</td>
                  {showStatus && (
                    <td>
                      <span className={`status ${row.status === 'cancelada' ? 'is-bad' : 'is-good'}`}>
                        {statusLabel(row.status ?? '')}
                      </span>
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  )
}

export function PortalView({ data, currency, onCurrencyChange, publicView = false }: PortalViewProps) {
  const financial = data.financial
  const project = data.project

  return (
    <div className="portal">
      <header className="portal-hero">
        <div>
          <p className="eyebrow">GooMaps · {publicView ? 'Enlace compartido' : 'Portal del cliente'}</p>
          <h1>{project.name}</h1>
          <p className="lede">
            {project.code} · {project.client?.name ?? 'Cliente'} · Gestor: {project.manager?.name ?? '—'}
          </p>
          <div className="hero-meta">
            <span className="chip">{statusLabel(project.status)}</span>
            <span>{formatDate(project.start_date)} — {formatDate(project.end_date)}</span>
            <span className="chip chip-gold">Solo lectura</span>
            {data.shared?.label && <span className="chip">{data.shared.label}</span>}
          </div>
        </div>
      </header>

      <section className="stats">
        <article className="stat">
          <span className="stat-label">Total planeado</span>
          <strong>
            <span className="stat-currency">{financial.display_currency}</span>
            {formatCentsAmount(financial.planned_total_cents)}
          </strong>
          <small>Presupuesto vigente</small>
        </article>
        <article className="stat">
          <span className="stat-label">Anticipos aplicados</span>
          <strong>
            <span className="stat-currency">{financial.display_currency}</span>
            {formatCentsAmount(financial.applied_advances_cents)}
          </strong>
          <small>Dinero recibido</small>
        </article>
        <article className="stat">
          <span className="stat-label">Facturado</span>
          <strong>
            <span className="stat-currency">{financial.display_currency}</span>
            {formatCentsAmount(financial.issued_invoices_cents)}
          </strong>
          <small>Solo facturas emitidas</small>
        </article>
        <article className={`stat stat-balance ${financial.balance_status}`}>
          <span className="stat-label">Saldo por pagar</span>
          <strong>
            <span className="stat-currency">{financial.display_currency}</span>
            {formatCentsAmount(financial.billable_balance_cents)}
          </strong>
          <small>
            {financial.balance_status === 'a_favor'
              ? 'Saldo a favor del cliente'
              : financial.balance_status === 'saldo_cero'
                ? 'Proyecto liquidado'
                : 'Pendiente de facturar'}
          </small>
        </article>
      </section>

      <section className="panel map-panel" id="mapa-dinero">
        <div className="panel-heading">
          <div>
            <p className="card-eyebrow">RN-22 / RN-23</p>
            <h2>Mapa del Dinero</h2>
          </div>
          <div className="map-controls">
            <span className="pill">
              {formatMoney(data.money_map.totals.total, data.money_map.totals.currency)}
            </span>
            <label className="currency-picker">
              <span>Divisa</span>
              <select value={currency} onChange={(event) => onCurrencyChange(event.target.value)}>
                {['MXN', 'USD', 'EUR'].map((code) => (
                  <option key={code} value={code}>{code}</option>
                ))}
              </select>
            </label>
          </div>
        </div>
        <MoneyMap data={data.money_map} />
      </section>

      {data.can_see_rates && data.team.length > 0 && (
        <section className="panel">
          <div className="panel-heading">
            <h3>Equipo y horas</h3>
            <span className="pill">Tarifas habilitadas por el gestor</span>
          </div>
          <div className="table-wrap">
            <table className="table">
              <thead>
                <tr>
                  <th>Persona</th>
                  <th>Rol</th>
                  <th>Horas</th>
                  <th>Tarifa / hora</th>
                  <th>Total</th>
                </tr>
              </thead>
              <tbody>
                {data.team.map((member) => (
                  <tr key={member.id}>
                    <td><strong>{member.name}</strong></td>
                    <td>{String(member.meta.role ?? '—')}</td>
                    <td>{member.hours ? formatHours(member.hours) : '—'}</td>
                    <td>{member.rate ? formatCents(member.rate_cents, member.currency) : '—'}</td>
                    <td className="amount">{formatCents(member.amount_cents, member.currency)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      )}

      <section className="panel">
        <div className="panel-heading">
          <h3>Costos extra</h3>
          <span className="muted">Total: {formatMoney(financial.planned_total, financial.display_currency)}</span>
        </div>
        <div className="extra-grid">
          {data.extras.map((extra) => (
            <article className={`extra-card ${extra.active ? '' : 'is-off'}`} key={extra.code}>
              <div>
                <strong>{extra.name}</strong>
                <span>{extra.percent}% · {extra.type === 'necesario' ? 'Necesario' : 'Opcional'}</span>
              </div>
              <div className="extra-amount">
                {formatCents(extra.amount_cents ?? 0, project.display_currency)}
                <small>{extra.active ? 'Activo' : 'Inactivo'}</small>
              </div>
            </article>
          ))}
        </div>
      </section>

      <div className="two-col">
        <MovementTable title="Anticipos" rows={data.advances} empty="Sin anticipos registrados." />
        <MovementTable title="Facturas" rows={data.invoices} empty="Sin facturas registradas." showStatus />
      </div>

      <MovementTable title="Gastos" rows={data.expenses} empty="Sin gastos registrados." />

      <footer className="portal-footer">
        <span>Generado el {formatDateTime(data.generated_at)}</span>
        <span>El tipo de cambio de cada movimiento queda congelado al registrarse.</span>
      </footer>
    </div>
  )
}
