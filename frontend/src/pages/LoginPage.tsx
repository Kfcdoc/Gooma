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
    <div className="login-shell">
      <div className="glow glow-left" aria-hidden="true" />
      <div className="glow glow-right" aria-hidden="true" />

      <section className="login-copy">
        <span className="brand-mark big" aria-hidden="true">G</span>
        <p className="eyebrow">GooMaps · Mapa del Dinero</p>
        <h1>
          Cada peso de tu proyecto,
          <span className="gold"> con nombre y destino.</span>
        </h1>
        <p className="lede">
          Presupuestos, horas, anticipos, facturas y divisas en un solo lugar.
          El cliente consulta su avance sin ver tarifas internas.
        </p>
        <ul className="highlights">
          <li><span className="tick">01</span> Sankey interactivo con tres columnas y divisa elegible.</li>
          <li><span className="tick">02</span> Bitácora inmutable y reportes PDF/Excel.</li>
          <li><span className="tick">03</span> Enlaces públicos revocables para el cliente.</li>
        </ul>
      </section>

      <section className="login-card">
        <div className="login-card-head">
          <p className="card-eyebrow">Acceso</p>
          <h2>Iniciar sesión</h2>
          <p className="muted">Usa una de las cuentas demo para recorrer la fase 6.</p>
        </div>

        <form onSubmit={submit} className="stack-form">
          <label className="field">
            <span>Correo</span>
            <input
              type="email"
              autoComplete="email"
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
              value={password}
              onChange={(event) => setPassword(event.target.value)}
              required
            />
          </label>

          {error && <p className="alert alert-error">{error}</p>}

          <button className="btn btn-gold" type="submit" disabled={busy}>
            {busy ? 'Entrando…' : 'Entrar a GooMaps'}
          </button>
        </form>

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
      </section>
    </div>
  )
}
