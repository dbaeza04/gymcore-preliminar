import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Activity, ArrowRight, CircleAlert } from 'lucide-react'
import { api, post } from '../api/client'
import Modal from '../components/Modal'
import { useAuth } from '../store/auth'
import type { ClassBooking, ClassSchedule } from '../types'

const schedulesKey = ['class-schedules']
const dateTime = new Intl.DateTimeFormat('es-MX', {
  weekday: 'short', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit',
})
const confirmed = (schedule: ClassSchedule) => schedule.bookings.filter(booking => booking.status === 'confirmed')

type Reservation = { type: 'book'; schedule: ClassSchedule } |
  { type: 'cancel'; schedule: ClassSchedule; booking: ClassBooking }

export default function ClassesPage() {
  const userId = useAuth(state => state.user?.id)
  const queryClient = useQueryClient()
  const [action, setAction] = useState<Reservation | null>(null)
  const [spot, setSpot] = useState(0)
  const [message, setMessage] = useState('')
  const schedules = useQuery({
    queryKey: schedulesKey,
    queryFn: () => api<{ data: ClassSchedule[] }>('/classes/schedules'),
  })
  const reservation = useMutation({
    mutationFn: (action: Reservation) => action.type === 'cancel'
      ? post<{ message: string }>('/class-bookings/' + action.booking.id + '/cancel')
      : post<{ message: string }>('/classes/schedules/' + action.schedule.id + '/book', { spot_number: spot || 1 }),
    onSuccess: result => {
      setAction(null)
      setMessage(result.message)
      void queryClient.invalidateQueries({ queryKey: schedulesKey })
    },
    onError: () => { void queryClient.invalidateQueries({ queryKey: schedulesKey }) },
  })

  function open(next: Reservation) {
    reservation.reset()
    setSpot(0)
    setAction(next)
  }

  const selected = schedules.data?.data.find(schedule => schedule.id === action?.schedule.id)
  const usedSpots = selected ? confirmed(selected) : []
  const isFull = selected ? usedSpots.length >= selected.capacity : false

  return <>
    <div className="page-title">
      <div><h1>Clases grupales</h1><p className="muted">Consulta horarios, reserva un lugar o cancela tu reserva.</p></div>
    </div>
    {message && <p className="success-note" role="status">{message}</p>}
    {schedules.isLoading && <p role="status">Cargando clases…</p>}
    {schedules.error && <p className="error-text" role="alert">{schedules.error.message}</p>}
    {schedules.data?.data.length === 0 && <p className="muted">No hay clases próximas.</p>}
    <div className="class-grid">
      {schedules.data?.data.map(schedule => {
        const used = confirmed(schedule).length
        const own = schedule.bookings.find(booking => booking.user_id === userId && booking.status !== 'cancelled')
        return <article className="panel class-card" key={schedule.id}>
          <div className="class-card-top"><span className="class-icon"><Activity size={22}/></span></div>
          <h2>{schedule.group_class.name}</h2>
          <p>{dateTime.format(new Date(schedule.starts_at))} · {schedule.duration_minutes} min</p>
          <div className="class-availability">
            <span>{used}/{schedule.capacity} lugares reservados</span>
            <div className="progress-track"><i style={{ width: used / schedule.capacity * 100 + '%' }}/></div>
          </div>
          {own ? <>
            <p className="tag">{own.status === 'waitlist' ? 'En lista de espera' : 'Lugar ' + own.spot_number + ' confirmado'}</p>
            <button className="secondary-button full" onClick={() => open({ type: 'cancel', schedule, booking: own })}>
              Cancelar reserva
            </button>
          </> : <button className="primary-button full" onClick={() => open({ type: 'book', schedule })}>
            Ver mapa y reservar <ArrowRight size={16}/>
          </button>}
        </article>
      })}
    </div>
    {action && <Modal
      title={(action.type === 'cancel' ? 'Cancelar reserva · ' : 'Reservar · ') + action.schedule.group_class.name}
      onClose={() => { if (!reservation.isPending) setAction(null) }}>
      {action.type === 'cancel' ? <p className="muted">Confirma para liberar tu lugar o salir de la lista de espera.</p> :
        !selected ? <p className="muted">Esta clase ya no está disponible.</p> :
        isFull ? <div className="waitlist-panel"><CircleAlert size={19}/><div>
          <b>Clase sin lugares disponibles</b><small>Recibirás una notificación si se libera un lugar.</small>
        </div></div> : <>
          <p className="muted">Selecciona un lugar disponible.</p>
          <div className="seat-map">{Array.from({ length: selected.capacity }, (_, index) => {
            const seat = index + 1
            const occupied = usedSpots.some(booking => booking.spot_number === seat)
            return <button key={seat} disabled={occupied} aria-pressed={seat === spot}
              className={'seat ' + (occupied ? 'occupied' : seat === spot ? 'chosen' : '')}
              onClick={() => setSpot(seat)}>{seat}</button>
          })}</div>
          <div className="seat-legend"><span><i/> Disponible</span><span><i className="occupied-dot"/> Ocupado</span><span><i className="chosen-dot"/> Tu selección</span></div>
        </>}
      {reservation.error && <p className="error-text" role="alert">{reservation.error.message}</p>}
      <button className="primary-button full" disabled={reservation.isPending || (
        action.type === 'book' && (!selected || (!isFull && (!spot || usedSpots.some(booking => booking.spot_number === spot))))
      )} onClick={() => reservation.mutate(action)}>
        {reservation.isPending ? 'Guardando…' : action.type === 'cancel' ? 'Confirmar cancelación' :
          isFull ? 'Unirme a lista de espera' : spot ? 'Confirmar lugar ' + spot : 'Confirmar lugar'}
      </button>
    </Modal>}
  </>
}
