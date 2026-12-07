import { useState } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { firstError } from '../lib/api'

const DEMO = [
  { label: 'Gestor', email: 'gestor@goomaps.local' },
  { label: 'Cliente', email: 'cliente@goomaps.local' },
  { label: 'Admin', email: 'admin@goomaps.local' },
]

export function LoginPage() {
  const { user, ready, login } = useAuth()
  const navigate = useNavigate()
  const [email, setEmail] = useState('gestor@goomaps.local')
  const [password, setPassword] = useState('password')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  if (ready && user) {
    return <Navigate to="/projects" replace />
  }

  async function submit(event: React.FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError(null)

    try {
      const account = await login(email, password)
      navigate(account.role === 'cliente' ? '/projects' : '/projects', { replace: true })
    } catch (caught) {
      setError(firstError(caught))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="login-page">
      <section className="login-form-side">
        <div className="login-form-wrap">
          <div className="brand">
            <span className="brand-mark" aria-hidden="true">G</span>
            <span>
              <span className="brand-name">GooMaps</span>
              <span className="brand-tag">Mapa del Dinero</span>
            </span>
          </div>

          <div className="login-heading">
            <p className="eyebrow">Acceso seguro</p>
            <h1>Bienvenido</h1>
            <p className="lede">
              Ingresa a tu panel para revisar presupuestos, horas, movimientos
              y el Mapa del Dinero de cada proyecto.
            </p>
          </div>

          <form onSubmit={submit} className="login-form">
            <label className="field">
              <span>Correo</span>
              <input
                type="email"
                autoComplete="email"
                placeholder="nombre@empresa.com"
                value={email}
                onChange={(event) => setEmail(event.target.value)}
                required
              />
            </label>

            <label className="field">
              <span>Contraseña</span>
              <input
                type="password"
                autoComplete="current-password"
                placeholder="Tu contraseña"
                value={password}
                onChange={(event) => setPassword(event.target.value)}
                required
              />
            </label>

            {error && <p className="alert alert-error">{error}</p>}

            <button className="btn btn-dark btn-block" type="submit" disabled={busy}>
              {busy ? 'Entrando…' : 'Entrar a GooMaps'}
            </button>

            <a className="login-secondary" href="#cuentas-demo">
              Usar una cuenta de demostración
            </a>
          </form>

          <div className="login-divider">Cuentas demo</div>

          <div className="demo-section" id="cuentas-demo">
            <div className="demo-row">
              {DEMO.map((account) => (
                <button
                  key={account.email}
                  type="button"
                  className="demo-chip"
                  onClick={() => {
                    setEmail(account.email)
                    setPassword('password')
                  }}
                >
                  <strong>{account.label}</strong>
                  <span>{account.email}</span>
                </button>
              ))}
            </div>
            <p className="demo-note">Contraseña demo: <code>password</code></p>
          </div>
        </div>
      </section>

      <aside className="login-brand-panel">
        <div className="login-brand-content">
          <span className="login-brand-badge" aria-hidden="true">G</span>
          <p className="login-brand-eyebrow">GooMaps · Mapa del Dinero</p>
          <p className="login-brand-quote">
            Cada peso de tu proyecto,
            <br />
            <em>con nombre y destino.</em>
          </p>
          <p className="login-brand-text">
            Presupuestos, tarifas, anticipos, facturas y divisas en un solo
            lugar. El cliente consulta su avance sin ver las tarifas internas.
          </p>
          <ul className="login-brand-points">
            <li>
              <span className="login-point-index">01</span>
              Sankey interactivo con tres columnas y divisa elegible.
            </li>
            <li>
              <span className="login-point-index">02</span>
              Bitácora inmutable y reportes PDF/Excel listos para auditar.
            </li>
            <li>
              <span className="login-point-index">03</span>
              Enlaces públicos revocables para el portal del cliente.
            </li>
          </ul>
        </div>
        <footer className="login-brand-footer">
          <span>Laravel · MongoDB · React</span>
          <span>Entorno de demostración</span>
        </footer>
      </aside>
    </div>
  )
}
