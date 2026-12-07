import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { api, firstError, type Project } from '../lib/api'
import { formatCentsAmount, formatHours, formatDate, statusLabel } from '../lib/format'

export function ProjectsPage() {
  const { user } = useAuth()
  const [projects, setProjects] = useState<Project[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [query, setQuery] = useState('')

  useEffect(() => {
    const controller = new AbortController()

    api
      .get<{ data: Project[] }>('/projects', controller.signal)
      .then((response) => setProjects(response.data))
      .catch((caught) => {
        if (!controller.signal.aborted) setError(firstError(caught))
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false)
      })

    return () => controller.abort()
  }, [])

  const canCreate = user?.role === 'admin' || user?.role === 'gestor'
  const filtered = projects.filter((project) => {
    const term = query.trim().toLowerCase()
    if (term === '') return true
    return `${project.name} ${project.code} ${project.client?.name ?? ''}`.toLowerCase().includes(term)
  })

  const activeProjects = projects.filter((project) => project.status === 'active').length
  const closedProjects = projects.length - activeProjects
  const totalHours = projects.reduce((sum, project) => sum + Number(project.totals.total_hours ?? 0), 0)
  const clientCount = new Set(
    projects.map((project) => project.client?.name).filter((name): name is string => Boolean(name)),
  ).size
  const plannedByCurrency = new Map<string, number>()

  for (const project of projects) {
    plannedByCurrency.set(
      project.base_currency,
      (plannedByCurrency.get(project.base_currency) ?? 0) + project.totals.planned_total_cents,
    )
  }

  return (
    <div className="page-stack">
      <header className="page-header">
        <div>
          <p className="eyebrow">Panel</p>
          <h1>Proyectos</h1>
          <p className="lede">
            {user?.role === 'cliente'
              ? 'Consulta el avance, los movimientos y el Mapa del Dinero de tus proyectos.'
              : 'Administra presupuestos, horas, movimientos y enlaces de consulta.'}
          </p>
        </div>
        <div className="header-actions">
          <label className="search-field">
            <span>Buscar</span>
            <input
              type="search"
              placeholder="Proyecto, código o cliente"
              value={query}
              onChange={(event) => setQuery(event.target.value)}
            />
          </label>
          {canCreate && (
            <Link className="btn btn-gold" to="/projects/new">Nuevo proyecto</Link>
          )}
        </div>
      </header>

      {error && <p className="alert alert-error">{error}</p>}

      {!loading && projects.length > 0 && (
        <section className="stats" aria-label="Resumen del portafolio">
          <article className="stat">
            <span className="stat-label">Proyectos</span>
            <strong>{projects.length}</strong>
            <small>
              {activeProjects} {activeProjects === 1 ? 'activo' : 'activos'} · {closedProjects}{' '}
              {closedProjects === 1 ? 'cerrado' : 'cerrados'}
            </small>
          </article>
          <article className="stat">
            <span className="stat-label">Clientes</span>
            <strong>{clientCount}</strong>
            <small>Con al menos un proyecto</small>
          </article>
          <article className="stat">
            <span className="stat-label">Horas registradas</span>
            <strong>{formatHours(totalHours)}</strong>
            <small>Acumulado del portafolio</small>
          </article>
          {[...plannedByCurrency.entries()].map(([currency, cents], index) => (
            <article className={`stat ${index === 0 ? 'is-total' : ''}`} key={currency}>
              <span className="stat-label">Planeado · {currency}</span>
              <strong>{formatCentsAmount(cents)}</strong>
              <small>Suma del portafolio</small>
            </article>
          ))}
        </section>
      )}

      {loading ? (
        <p className="muted">Cargando proyectos…</p>
      ) : filtered.length === 0 ? (
        <div className="empty-state">
          <h3>No hay proyectos para mostrar</h3>
          <p>
            {canCreate
              ? 'Crea el primero para empezar a registrar horas y movimientos.'
              : 'El gestor aún no ha compartido un proyecto contigo.'}
          </p>
          {canCreate && <Link className="btn btn-gold" to="/projects/new">Crear proyecto</Link>}
        </div>
      ) : (
        <div className="project-grid">
          {filtered.map((project) => (
            <article className="project-card" key={project.id}>
              <div className="project-card-top">
                <span className="chip">{project.code}</span>
                <span className={`status ${project.status === 'closed' ? 'is-bad' : 'is-good'}`}>
                  {statusLabel(project.status)}
                </span>
              </div>
              <h2>{project.name}</h2>
              <p className="muted">{project.client?.name ?? 'Sin cliente'}</p>
              <p className="project-dates">
                {formatDate(project.start_date)} — {formatDate(project.end_date)}
              </p>

              <dl className="mini-stats">
                <div>
                  <dt>Planeado · {project.base_currency}</dt>
                  <dd>{formatCentsAmount(project.totals.planned_total_cents)}</dd>
                </div>
                <div>
                  <dt>Costo real · {project.base_currency}</dt>
                  <dd>{formatCentsAmount(project.totals.actual_base_cost_cents)}</dd>
                </div>
                <div>
                  <dt>Horas</dt>
                  <dd>{formatHours(project.totals.total_hours)}</dd>
                </div>
              </dl>

              <div className="project-card-actions">
                <Link className="btn btn-small" to={`/projects/${project.id}`}>
                  {user?.role === 'cliente' ? 'Ver portal' : 'Abrir proyecto'}
                </Link>
                {canCreate && (
                  <Link className="btn btn-ghost btn-small" to={`/projects/${project.id}/edit`}>
                    Editar
                  </Link>
                )}
              </div>
            </article>
          ))}
        </div>
      )}
    </div>
  )
}
