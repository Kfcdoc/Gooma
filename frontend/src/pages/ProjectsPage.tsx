import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { api, firstError, type Project } from '../lib/api'
import { formatCents, formatHours, formatDate, statusLabel } from '../lib/format'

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

  return (
    <div className="page-stack">
      <header className="page-header">
        <div>
          <p className="eyebrow">Portafolio</p>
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

      {loading ? (
        <p className="muted">Cargando proyectos…</p>
      ) : filtered.length === 0 ? (
        <div className="empty-state">
          <h3>No hay proyectos para mostrar</h3>
          <p>{canCreate ? 'Crea el primero para empezar a registrar horas y movimientos.' : 'El gestor aún no ha compartido un proyecto contigo.'}</p>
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
                  <dt>Planeado</dt>
                  <dd>{formatCents(project.totals.planned_total_cents, project.base_currency)}</dd>
                </div>
                <div>
                  <dt>Costo real</dt>
                  <dd>{formatCents(project.totals.actual_base_cost_cents, project.base_currency)}</dd>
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
