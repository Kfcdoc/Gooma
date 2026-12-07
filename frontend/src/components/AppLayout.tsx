import { NavLink, Outlet, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'

export function AppLayout() {
  const { user, logout } = useAuth()
  const navigate = useNavigate()

  const roleLabel =
    user?.role === 'admin' ? 'Administrador' : user?.role === 'gestor' ? 'Gestor' : 'Cliente'

  return (
    <div className="app-shell">
      <div className="glow glow-left" aria-hidden="true" />
      <div className="glow glow-right" aria-hidden="true" />

      <header className="app-topbar">
        <button className="brand brand-button" onClick={() => navigate('/projects')}>
          <span className="brand-mark" aria-hidden="true">G</span>
          <span>
            <span className="brand-name">GooMaps</span>
            <span className="brand-tag">Mapa del Dinero</span>
          </span>
        </button>

        <nav className="app-nav">
          <NavLink to="/projects" className={({ isActive }) => `nav-link ${isActive ? 'is-active' : ''}`}>
            Proyectos
          </NavLink>
        </nav>

        <div className="app-user">
          <div>
            <strong>{user?.name ?? 'Invitado'}</strong>
            <span>{roleLabel}</span>
          </div>
          <button
            className="btn btn-ghost btn-small"
            onClick={async () => {
              await logout()
              navigate('/login')
            }}
          >
            Salir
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
  )
}
