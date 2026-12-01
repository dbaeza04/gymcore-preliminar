import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, CircleAlert, Search } from 'lucide-react'
import { api } from '../api/client'
import LoadingState from '../components/LoadingState'
import Modal from '../components/Modal'
import type { Checkin, Membership, Paginated, User } from '../types'

type Student = User & {
  checkins: Checkin[]
  current_membership: Membership | null
  memberships: Membership[]
}

const calendarDay = new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/Mexico_City' })
const reportTime = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium', timeStyle: 'short' })
const reportLabels: Record<Checkin['state'], string> = {
  energetic: 'Energético', tired: 'Cansado', pain: 'Con dolor',
}

function membershipLabel(student: Student) {
  if (student.current_membership) return 'Activa'
  const latest = student.memberships[0]
  if (!latest) return 'Sin plan'
  const today = calendarDay.format(new Date())
  if (latest.status === 'active') return latest.starts_at.slice(0, 10) > today ? 'Programada' : 'Vencida'
  return ({ expired: 'Vencida', frozen: 'Congelada', cancelled: 'Cancelada' } as Record<string, string>)[latest.status] ?? 'Inactiva'
}

export default function ClientsPage() {
  const [search, setSearch] = useState('')
  const [onlyAlerts, setOnlyAlerts] = useState(false)
  const [page, setPage] = useState(1)
  const [selected, setSelected] = useState<Student | null>(null)
  const clients = useQuery({
    queryKey: ['coach-clients', search, onlyAlerts, page],
    queryFn: () => api<{ data: Paginated<Student> }>('/coach/clients?' + new URLSearchParams({
      search: search.trim(), pain: onlyAlerts ? '1' : '0', page: String(page),
    })),
  })

  const results = clients.data?.data
  const lastReport = selected?.checkins[0]

  return <>
    <div className="page-title">
      <div><h1>Alumnos</h1><p className="muted">Consulta membresías, objetivos y reportes de entrenamiento.</p></div>
    </div>
    <section className="panel students-panel">
      <div className="toolbar">
        <div className="search-box"><Search size={17} aria-hidden="true"/>
          <input type="search" aria-label="Buscar por nombre o correo" placeholder="Buscar por nombre o correo"
            value={search} onChange={event => {
              setSearch(event.target.value)
              setPage(1)
            }}/>
        </div>
        <div className="segmented" role="group" aria-label="Filtrar alumnos">
          <button aria-pressed={!onlyAlerts} className={!onlyAlerts ? 'selected' : ''} onClick={() => {
            setOnlyAlerts(false)
            setPage(1)
          }}>Todos</button>
          <button aria-pressed={onlyAlerts} className={onlyAlerts ? 'selected' : ''} onClick={() => {
            setOnlyAlerts(true)
            setPage(1)
          }}>Con alerta</button>
        </div>
      </div>
      {clients.isPending && <LoadingState label="Cargando alumnos"/>}
      {clients.isError && <div className="students-feedback">
        <p className="error-text" role="alert">No se pudieron cargar los alumnos.</p>
        <button className="secondary-button" onClick={() => void clients.refetch()}>Reintentar</button>
      </div>}
      {results?.data.length === 0 && <p className="muted">No se encontraron alumnos con ese filtro.</p>}
      {results && results.data.length > 0 && <ul className="student-grid">
        {results.data.map(student => {
          const report = student.checkins[0]
          return <li className="student-card" key={student.id}>
            <div className="person-cell">
              <span className="avatar" aria-hidden="true">{student.name.slice(0, 1)}</span>
              <div><b>{student.name}</b><small>{student.email}</small></div>
            </div>
            <dl className="student-facts">
              <div><dt>Objetivo</dt><dd>{student.primary_goal || 'Sin definir'}</dd></div>
              <div><dt>Membresía</dt><dd><span className={'tag' + (student.current_membership ? ' success' : '')}>{membershipLabel(student)}</span></dd></div>
              <div><dt>Último reporte</dt><dd>{report?.state === 'pain'
                ? <span className="tag danger"><CircleAlert size={14} aria-hidden="true"/> Con dolor</span>
                : report ? reportLabels[report.state] : 'Sin reporte'}</dd></div>
            </dl>
            <button className="secondary-button student-open" aria-label={'Ver ficha de ' + student.name}
              onClick={() => setSelected(student)}>Ver ficha <ArrowRight size={16} aria-hidden="true"/></button>
          </li>
        })}
      </ul>}
      {results && results.last_page > 1 && <div className="inline-actions student-pagination">
        <button className="secondary-button" disabled={page === 1} onClick={() => setPage(page - 1)}>Anterior</button>
        <span>Página {page} de {results.last_page}</span>
        <button className="secondary-button" disabled={page === results.last_page} onClick={() => setPage(page + 1)}>Siguiente</button>
      </div>}
    </section>
    {selected && <Modal title={'Ficha de ' + selected.name} onClose={() => setSelected(null)}>
      <dl className="student-details">
        <div><dt>Correo electrónico</dt><dd>{selected.email}</dd></div>
        <div><dt>Objetivo</dt><dd>{selected.primary_goal || 'Sin definir'}</dd></div>
        <div><dt>Membresía</dt><dd>{membershipLabel(selected)}</dd></div>
        <div><dt>Lesiones o molestias registradas</dt><dd>{selected.previous_injuries?.join(', ') || 'Sin registros'}</dd></div>
        <div><dt>Último reporte</dt><dd>{lastReport
          ? reportLabels[lastReport.state] + ' · ' + reportTime.format(new Date(lastReport.reported_at))
          : 'Sin reporte'}</dd></div>
      </dl>
      <button className="secondary-button full" onClick={() => setSelected(null)}>Cerrar ficha</button>
    </Modal>}
  </>
}
