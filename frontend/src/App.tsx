import type { ReactNode } from 'react'
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import './App.css'
import { AuthProvider, useAuth } from './auth/AuthContext'
import { AppLayout } from './components/AppLayout'
import { LoginPage } from './pages/LoginPage'
import { ProjectDetailPage } from './pages/ProjectDetailPage'
import { ProjectFormPage } from './pages/ProjectFormPage'
import { ProjectsPage } from './pages/ProjectsPage'
import { ReportsPage } from './pages/ReportsPage'
import { SharedPortalPage } from './pages/SharedPortalPage'

function RequireSession({ children }: { children: ReactNode }) {
  const { user, ready } = useAuth()

  if (!ready) {
    return (
      <div className="boot-screen">
        <span className="brand-mark big" aria-hidden="true">G</span>
        <p className="muted">Preparando GooMaps…</p>
      </div>
    )
  }

  if (!user) {
    return <Navigate to="/login" replace />
  }

  return <>{children}</>
}

function ManagerOnly({ children }: { children: ReactNode }) {
  const { user } = useAuth()

  if (user?.role === 'cliente') {
    return <Navigate to="/projects" replace />
  }

  return <>{children}</>
}

function NotFoundPage() {
  return (
    <div className="page-stack">
      <div className="empty-state">
        <p className="eyebrow">404</p>
        <h2>Esta página no existe</h2>
        <p>Revisa la dirección o vuelve al portafolio de proyectos.</p>
        <a className="btn btn-gold" href="/projects">Ir a proyectos</a>
      </div>
    </div>
  )
}

export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <Routes>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/portal/:token" element={<SharedPortalPage />} />

          <Route
            element={
              <RequireSession>
                <AppLayout />
              </RequireSession>
            }
          >
            <Route index element={<Navigate to="/projects" replace />} />
            <Route path="/projects" element={<ProjectsPage />} />
            <Route
              path="/projects/new"
              element={
                <ManagerOnly>
                  <ProjectFormPage />
                </ManagerOnly>
              }
            />
            <Route path="/projects/:id" element={<ProjectDetailPage />} />
            <Route
              path="/projects/:id/edit"
              element={
                <ManagerOnly>
                  <ProjectFormPage />
                </ManagerOnly>
              }
            />
            <Route
              path="/projects/:id/reports"
              element={
                <ManagerOnly>
                  <ReportsPage />
                </ManagerOnly>
              }
            />
            <Route path="*" element={<NotFoundPage />} />
          </Route>
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  )
}
