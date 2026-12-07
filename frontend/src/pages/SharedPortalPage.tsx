import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { PortalView } from '../components/PortalView'
import { api, ApiError, firstError, type PortalData } from '../lib/api'

/**
 * CU-15: portal público de solo lectura. No requiere sesión: el token del
 * enlace se valida por hash en el backend y puede revocarse o expirar.
 */
export function SharedPortalPage() {
  const { token } = useParams()
  const [currency, setCurrency] = useState('MXN')
  const [data, setData] = useState<PortalData | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [missing, setMissing] = useState(false)
  const [reloadKey, setReloadKey] = useState(0)

  useEffect(() => {
    if (!token) return
    const controller = new AbortController()
    setLoading(true)
    setError(null)
    setMissing(false)

    api
      .get<{ data: PortalData }>(`/shared/${token}?currency=${currency}`, controller.signal)
      .then((response) => setData(response.data))
      .catch((caught) => {
        if (controller.signal.aborted) return
        if (caught instanceof ApiError && caught.status === 404) {
          setMissing(true)
        } else {
          setError(firstError(caught))
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false)
      })

    return () => controller.abort()
  }, [token, currency, reloadKey])

  if (loading && !data) {
    return (
      <div className="public-shell">
        <PublicTopbar />
        <div className="public-body">
          <p className="muted">Abriendo el portal del proyecto…</p>
        </div>
      </div>
    )
  }

  if (missing) {
    return (
      <div className="public-shell">
        <PublicTopbar />
        <div className="public-body">
          <section className="public-message panel">
            <p className="eyebrow">Enlace no disponible</p>
            <h1>Este enlace expiró o fue revocado</h1>
            <p className="lede">
              Por seguridad, los enlaces de consulta pueden revocarse en cualquier momento.
              Pide al gestor del proyecto que genere uno nuevo.
            </p>
            <Link className="btn btn-gold" to="/login">Ir a GooMaps</Link>
          </section>
        </div>
      </div>
    )
  }

  if (error || !data) {
    return (
      <div className="public-shell">
        <PublicTopbar />
        <div className="public-body">
          <section className="public-message panel">
            <p className="eyebrow">No fue posible cargar</p>
            <h1>Ocurrió un problema al consultar el portal</h1>
            <p className="lede">{error ?? 'Intenta de nuevo en unos minutos.'}</p>
            <button className="btn btn-gold" type="button" onClick={() => setReloadKey((key) => key + 1)}>
              Reintentar
            </button>
          </section>
        </div>
      </div>
    )
  }

  return (
    <div className="public-shell">
      <PublicTopbar />
      <div className="public-body">
        <PortalView
          data={data}
          currency={currency}
          onCurrencyChange={setCurrency}
          publicView
        />
      </div>
      <footer className="app-footer">
        <span>GooMaps · Enlace de solo lectura</span>
        <span>Los montos conservan el tipo de cambio de cada movimiento.</span>
      </footer>
    </div>
  )
}

function PublicTopbar() {
  return (
    <header className="public-topbar">
      <Link className="brand brand-button" to="/login">
        <span className="brand-mark" aria-hidden="true">G</span>
        <span>
          <span className="brand-name">GooMaps</span>
          <span className="brand-tag">Portal del cliente</span>
        </span>
      </Link>
      <span className="chip chip-gold">Solo lectura · Enlace compartido</span>
    </header>
  )
}
