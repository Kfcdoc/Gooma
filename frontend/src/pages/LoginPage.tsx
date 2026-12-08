import { useState } from 'react'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { firstError } from '../lib/api'

export function LoginPage() {
  const { user, ready, login } = useAuth()
  const navigate = useNavigate()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [showPassword, setShowPassword] = useState(false)
  const [resetHint, setResetHint] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  if (ready && user) {
    return <Navigate to="/projects" replace />
  }

  async function submit(event: React.FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError(null)
    setResetHint(false)

    try {
      await login(email, password)
      navigate('/projects', { replace: true })
    } catch (caught) {
      setError(firstError(caught))
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="login-page">
      <aside className="login-visual">
        <Link className="brand login-logo" to="/login">
          <span className="brand-mark" aria-hidden="true">G</span>
          <span>
            <span className="brand-name">GooMaps</span>
            <span className="brand-tag">Mapa del Dinero</span>
          </span>
        </Link>

        <div className="login-visual-copy">
          <span className="login-visual-rule" aria-hidden="true" />
          <p className="login-visual-phrase">
            Cada peso,
            <br />
            <em>con destino.</em>
          </p>
        </div>
      </aside>

      <main className="login-form-side">
        <div className="login-form-wrap">
          <header className="login-heading">
            <p className="eyebrow">GooMaps</p>
            <h1>Iniciar sesión</h1>
            <p className="lede">
              Accede con tu cuenta corporativa para consultar proyectos,
              presupuestos y el Mapa del Dinero.
            </p>
          </header>

          <form onSubmit={submit} className="login-form" noValidate>
            <label className="field">
              <span>Correo</span>
              <input
                type="email"
                autoComplete="email"
                placeholder="tu@empresa.com"
                value={email}
                onChange={(event) => setEmail(event.target.value)}
                required
              />
            </label>

            <label className="field">
              <span>Contraseña</span>
              <span className="password-field">
                <input
                  type={showPassword ? 'text' : 'password'}
                  autoComplete="current-password"
                  placeholder="Tu contraseña"
                  value={password}
                  onChange={(event) => setPassword(event.target.value)}
                  required
                />
                <button
                  className="password-toggle"
                  type="button"
                  aria-label={showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                  aria-pressed={showPassword}
                  onClick={() => setShowPassword((visible) => !visible)}
                >
                  {showPassword ? (
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                      <path d="M3 3l18 18" />
                      <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8" />
                      <path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c5 0 9 4.5 9 7a11.8 11.8 0 0 1-3 4.3" />
                      <path d="M6.2 6.6A12.1 12.1 0 0 0 3 12c0 2.5 4 7 9 7a10.6 10.6 0 0 0 4.2-.9" />
                    </svg>
                  ) : (
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                      <path d="M3 12c0-2.5 4-7 9-7s9 4.5 9 7-4 7-9 7-9-4.5-9-7Z" />
                      <circle cx="12" cy="12" r="2.4" />
                    </svg>
                  )}
                  <span>{showPassword ? 'Ocultar' : 'Mostrar'}</span>
                </button>
              </span>
            </label>

            {error && (
              <div className="login-error" role="alert">
                <strong>No pudimos iniciar sesión</strong>
                <span>{error}</span>
              </div>
            )}

            <button className="btn btn-gold btn-block login-submit" type="submit" disabled={busy}>
              {busy ? 'Entrando…' : 'Entrar'}
            </button>

            <button
              className="login-forgot"
              type="button"
              onClick={() => setResetHint((visible) => !visible)}
            >
              ¿Olvidaste tu contraseña?
            </button>

            {resetHint && (
              <p className="login-hint" role="status">
                Pide al administrador de tu cuenta que restablezca la contraseña.
              </p>
            )}
          </form>

          <p className="login-legal">
            Acceso restringido · Uso interno de GooMaps
          </p>
        </div>
      </main>
    </div>
  )
}
