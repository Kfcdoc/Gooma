import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'
import { api, firstError, type Client, type Project, type User } from '../lib/api'
import { addDays, today } from '../lib/format'

interface FormState {
  name: string
  code: string
  client_id: string
  manager_id: string
  description: string
  base_currency: string
  start_date: string
  end_date: string
  status: 'active' | 'closed'
  show_rates_to_client: boolean
}

const EMPTY: FormState = {
  name: '',
  code: '',
  client_id: '',
  manager_id: '',
  description: '',
  base_currency: 'MXN',
  start_date: today(),
  end_date: addDays(today(), 30),
  status: 'active',
  show_rates_to_client: false,
}

export function ProjectFormPage() {
  const { id } = useParams()
  const editing = Boolean(id)
  const navigate = useNavigate()
  const { user } = useAuth()

  const [form, setForm] = useState<FormState>(EMPTY)
  const [clients, setClients] = useState<Client[]>([])
  const [managers, setManagers] = useState<User[]>([])
  const [loading, setLoading] = useState(editing)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    const controller = new AbortController()

    api
      .get<{ data: Client[] }>('/clients', controller.signal)
      .then((response) => setClients(response.data))
      .catch(() => undefined)

    if (user?.role === 'admin') {
      api
        .get<{ data: User[] }>('/users', controller.signal)
        .then((response) => setManagers(response.data.filter((item) => item.role === 'gestor')))
        .catch(() => undefined)
    }

    return () => controller.abort()
  }, [user?.role])

  // En alta, preselecciona el primer cliente cuando llega el catálogo.
  useEffect(() => {
    if (editing || clients.length === 0) return
    setForm((current) =>
      current.client_id === '' ? { ...current, client_id: clients[0].id } : current,
    )
  }, [editing, clients])

  useEffect(() => {
    if (!editing || !id) {
      setLoading(false)
      return
    }

    const controller = new AbortController()
    setLoading(true)

    api
      .get<{ data: Project }>(`/projects/${id}`, controller.signal)
      .then((response) => {
        const project = response.data
        setForm({
          name: project.name,
          code: project.code,
          client_id: project.client?.id ?? project.client_id ?? '',
          manager_id: project.manager?.id ?? project.manager_id ?? user?.id ?? '',
          description: project.description ?? '',
          base_currency: project.base_currency,
          start_date: project.start_date,
          end_date: project.end_date,
          status: project.status,
          show_rates_to_client: Boolean(project.show_rates_to_client),
        })
      })
      .catch((caught) => setError(firstError(caught)))
      .finally(() => setLoading(false))

    return () => controller.abort()
  }, [editing, id, user?.id])

  // Asegura que un gestor siempre figure como responsable de lo que crea.
  useEffect(() => {
    if (user?.role === 'gestor') {
      setForm((current) => ({ ...current, manager_id: user.id }))
    }
  }, [user])

  function update<K extends keyof FormState>(key: K, value: FormState[K]) {
    setForm((current) => ({ ...current, [key]: value }))
  }

  async function submit(event: React.FormEvent) {
    event.preventDefault()
    setSaving(true)
    setError(null)

    const payload = {
      name: form.name,
      code: form.code.trim() === '' ? undefined : form.code,
      client_id: form.client_id,
      manager_id: form.manager_id,
      description: form.description.trim() === '' ? null : form.description,
      base_currency: form.base_currency,
      start_date: form.start_date,
      end_date: form.end_date,
      status: form.status,
      show_rates_to_client: form.show_rates_to_client,
    }

    try {
      const response = editing && id
        ? await api.put<{ data: Project }>(`/projects/${id}`, payload)
        : await api.post<{ data: Project }>('/projects', payload)

      navigate(`/projects/${response.data.id}`)
    } catch (caught) {
      setError(firstError(caught))
    } finally {
      setSaving(false)
    }
  }

  if (user?.role === 'cliente') {
    return <p className="alert alert-error">El portal del cliente es de solo lectura.</p>
  }

  return (
    <div className="page-stack narrow">
      <header className="page-header">
        <div>
          <p className="eyebrow">{editing ? 'Editar' : 'Nuevo'}</p>
          <h1>{editing ? 'Editar proyecto' : 'Crear proyecto'}</h1>
          <p className="lede">
            El presupuesto y los costos extra se configuran desde el detalle del proyecto.
          </p>
        </div>
        <Link className="btn btn-ghost" to={id ? `/projects/${id}` : '/projects'}>Volver</Link>
      </header>

      {error && <p className="alert alert-error">{error}</p>}
      {loading ? (
        <p className="muted">Cargando proyecto…</p>
      ) : (
        <form className="panel form-panel" onSubmit={submit}>
          <div className="form-grid">
            <label className="field span-2">
              <span>Nombre</span>
              <input
                value={form.name}
                onChange={(event) => update('name', event.target.value)}
                required
                maxLength={150}
              />
            </label>

            <label className="field">
              <span>Código</span>
              <input
                value={form.code}
                onChange={(event) => update('code', event.target.value)}
                placeholder="Se genera si se deja vacío"
                maxLength={40}
              />
            </label>

            <label className="field">
              <span>Cliente</span>
              <select
                value={form.client_id}
                onChange={(event) => update('client_id', event.target.value)}
                required
              >
                <option value="">Selecciona un cliente</option>
                {clients.map((client) => (
                  <option key={client.id} value={client.id}>{client.name}</option>
                ))}
              </select>
            </label>

            {user?.role === 'admin' && (
              <label className="field">
                <span>Gestor responsable</span>
                <select
                  value={form.manager_id}
                  onChange={(event) => update('manager_id', event.target.value)}
                  required
                >
                  <option value="">Selecciona un gestor</option>
                  {managers.map((manager) => (
                    <option key={manager.id} value={manager.id}>{manager.name}</option>
                  ))}
                </select>
              </label>
            )}

            <label className="field">
              <span>Divisa base</span>
              <select
                value={form.base_currency}
                onChange={(event) => update('base_currency', event.target.value)}
              >
                {['MXN', 'USD', 'EUR'].map((code) => (
                  <option key={code} value={code}>{code}</option>
                ))}
              </select>
            </label>

            <label className="field">
              <span>Inicio</span>
              <input
                type="date"
                value={form.start_date}
                onChange={(event) => update('start_date', event.target.value)}
                required
              />
            </label>

            <label className="field">
              <span>Fin</span>
              <input
                type="date"
                value={form.end_date}
                onChange={(event) => update('end_date', event.target.value)}
                required
              />
            </label>

            <label className="field">
              <span>Estado</span>
              <select
                value={form.status}
                onChange={(event) => update('status', event.target.value as FormState['status'])}
              >
                <option value="active">Activo</option>
                <option value="closed">Cerrado</option>
              </select>
            </label>

            <label className="field span-2">
              <span>Descripción</span>
              <textarea
                rows={4}
                value={form.description}
                onChange={(event) => update('description', event.target.value)}
                maxLength={2000}
              />
            </label>

            <label className="check-field span-2">
              <input
                type="checkbox"
                checked={form.show_rates_to_client}
                onChange={(event) => update('show_rates_to_client', event.target.checked)}
              />
              <span>
                Mostrar tarifas por persona al cliente (RN-21). Si está desactivado, el portal
                solo muestra montos agregados.
              </span>
            </label>
          </div>

          <div className="form-actions">
            <button className="btn btn-gold" type="submit" disabled={saving}>
              {saving ? 'Guardando…' : editing ? 'Guardar cambios' : 'Crear proyecto'}
            </button>
          </div>
        </form>
      )}
    </div>
  )
}
