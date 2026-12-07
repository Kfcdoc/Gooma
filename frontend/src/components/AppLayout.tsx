import { useState } from 'react'
import { Link, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'

type IconName = 'projects' | 'reports' | 'audit' | 'portal' | 'logout' | 'menu' | 'close'

function Icon({ name, className = 'sidebar-icon' }: { name: IconName; className?: string }) {
  const props = {
    className,
    viewBox: '0 0 24 24',
    fill: 'none',
    stroke: 'currentColor',
    strokeWidth: 1.8,
    strokeLinecap: 'round' as const,
    strokeLinejoin: 'round' as const,
    'aria-hidden': true,
  }

  switch (name) {
    case 'projects':
      return (
        <svg {...props}>
          <rect x="3" y="3" width="7" height="7" rx="1.5" />
          <rect x="14" y="3" width="7" height="7" rx="1.5" />
          <rect x="3" y="14" width="7" height="7" rx="1.5" />
          <rect x="14" y="14" width="7" height="7" rx="1.5" />
        </svg>
      )
    case 'reports':
      return (
        <svg {...props}>
          <path d="M4 19V5" />
          <path d="M4 19h16" />
          <path d="M8 15v-4" />
          <path d="M12 15V8" />
          <path d="M16 15v-6" />
        </svg>
      )
    case 'audit':
      return (
        <svg {...props}>
          <path d="M3 12a9 9 0 1 0 3-6.7" />
          <path d="M3 4v5h5" />
          <path d="M12 7v5l3 2" />
        </svg>
      )
    case 'portal':
      return (
        <svg {...props}>
          <rect x="3" y="4" width="18" height="16" rx="2" />
          <path d="M3 9h18" />
          <path d="M8 4v5" />
        </svg>
      )
    case 'logout':
      return (
        <svg {...props}>
          <path d="M10 17l5-5-5-5" />
          <path d="M15 12H3" />
          <path d="M15 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4" />
        </svg>
      )
    case 'menu':
      return (
        <svg {...props}>
          <path d="M4 7h16" />
          <path d="M4 12h16" />
          <path d="M4 17h16" />
        </svg>
      )
    case 'close':
      return (
        <svg {...props}>
          <path d="M6 6l12 12" />
          <path d="M18 6L6 18" />
        </svg>
      )
  }
}

function initials(name: string | undefined): string {
  if (!name) return 'GM'
  const parts = name.trim().split(/\s+/).slice(0, 2)
  const value = parts.map((part) => part.charAt(0).toUpperCase()).join('')
  return value || 'GM'
}

export function AppLayout() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const { pathname, hash } = useLocation()
  const [menuOpen, setMenuOpen] = useState(false)

  const roleLabel =
    user?.role === 'admin' ? 'Administrador' : user?.role === 'gestor' ? 'Gestor' : 'Cliente'
  const isClient = user?.role === 'cliente'

  const match = /^\/projects\/([^/]+)/.exec(pathname)
  const projectId = match && match[1] !== 'new' ? match[1] : null
  const inProject = Boolean(projectId)
  const onReports = pathname.endsWith('/reports')
  const auditActive = onReports && hash === '#bitacora'
  const reportsActive = onReports && !auditActive
  const portalHash = hash === '#portal-cliente'
  const projectsActive =
    pathname === '/projects' ||
    pathname === '/projects/new' ||
    (inProject && !onReports && !isClient && !portalHash)
  const portalActive = inProject && (isClient || portalHash)

  const title =
    pathname === '/projects'
      ? 'Proyectos'
      : pathname === '/projects/new'
        ? 'Nuevo proyecto'
        : pathname.endsWith('/edit')
          ? 'Editar proyecto'
          : onReports
            ? 'Bitácora y reportes'
            : inProject
              ? isClient
                ? 'Portal del cliente'
                : 'Detalle del proyecto'
              : 'Panel'

  const closeMenu = () => setMenuOpen(false)

  async function signOut() {
    await logout()
    navigate('/login')
  }

  return (
    <div className="app-shell">
      <aside className={`sidebar ${menuOpen ? 'is-open' : ''}`} aria-label="Navegación principal">
        <Link className="sidebar-brand" to="/projects" onClick={closeMenu}>
          <span className="brand-mark" aria-hidden="true">G</span>
          <span>
            <span className="brand-name">GooMaps</span>
            <span className="brand-tag">Mapa del Dinero</span>
          </span>
        </Link>

        <div className="sidebar-section">
          <p className="sidebar-section-label">{isClient ? 'Portal' : 'Operación'}</p>
          <nav className="sidebar-nav">
            <Link
              className={`sidebar-link ${projectsActive ? 'is-active' : ''}`}
              to="/projects"
              onClick={closeMenu}
            >
              <Icon name="projects" />
              Proyectos
            </Link>

            {!isClient &&
              (inProject ? (
                <Link
                  className={`sidebar-link ${reportsActive ? 'is-active' : ''}`}
                  to={`/projects/${projectId}/reports`}
                  onClick={closeMenu}
                >
                  <Icon name="reports" />
                  Reportes
                </Link>
              ) : (
                <span className="sidebar-link is-disabled" title="Abre un proyecto para consultar sus reportes">
                  <Icon name="reports" />
                  Reportes
                </span>
              ))}

            {!isClient &&
              (inProject ? (
                <Link
                  className={`sidebar-link ${auditActive ? 'is-active' : ''}`}
                  to={`/projects/${projectId}/reports#bitacora`}
                  onClick={closeMenu}
                >
                  <Icon name="audit" />
                  Bitácora
                </Link>
              ) : (
                <span className="sidebar-link is-disabled" title="Abre un proyecto para consultar su bitácora">
                  <Icon name="audit" />
                  Bitácora
                </span>
              ))}

            {inProject ? (
              <Link
                className={`sidebar-link ${portalActive ? 'is-active' : ''}`}
                to={isClient ? `/projects/${projectId}` : `/projects/${projectId}#portal-cliente`}
                onClick={closeMenu}
              >
                <Icon name="portal" />
                Portal cliente
              </Link>
            ) : (
              <span className="sidebar-link is-disabled" title="Abre un proyecto para consultar su portal">
                <Icon name="portal" />
                Portal cliente
              </span>
            )}
          </nav>
        </div>

        <div className="sidebar-card">
          <span className="sidebar-card-eyebrow">Mapa del Dinero</span>
          <strong>Cada peso, con destino.</strong>
          <p>Presupuesto, horas y movimientos en una sola lectura.</p>
        </div>
      </aside>

      <button
        className={`sidebar-backdrop ${menuOpen ? 'is-open' : ''}`}
        type="button"
        aria-label="Cerrar menú"
        onClick={closeMenu}
      />

      <div className="app-frame">
        <header className="topbar">
          <div className="topbar-left">
            <button
              className="menu-button"
              type="button"
              aria-label={menuOpen ? 'Cerrar menú' : 'Abrir menú'}
              aria-expanded={menuOpen}
              onClick={() => setMenuOpen((open) => !open)}
            >
              <Icon name={menuOpen ? 'close' : 'menu'} className="menu-icon" />
            </button>
            <div className="topbar-context">
              <span className="topbar-label">GooMaps</span>
              <strong className="topbar-title">{title}</strong>
            </div>
          </div>

          <div className="topbar-actions">
            <div className="topbar-user">
              <div>
                <strong>{user?.name ?? 'Invitado'}</strong>
                <span>{roleLabel}</span>
              </div>
              <div className="avatar" aria-hidden="true">{initials(user?.name)}</div>
            </div>
            <button className="logout-button" type="button" onClick={() => void signOut()}>
              <Icon name="logout" className="logout-icon" />
              <span>Cerrar sesión</span>
            </button>
          </div>
        </header>

        <main className="app-main">
          <Outlet />
        </main>

        <footer className="app-footer">
          <span>GooMaps · Gestión de costos de proyectos de software</span>
          <span>Laravel 13 · MongoDB 8 · React 19</span>
        </footer>
      </div>
    </div>
  )
}
