import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useNavigate } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Activity, Link2, RefreshCw, Upload, Watch } from 'lucide-react'
import { api, post } from '../api/client'
import LoadingState from '../components/LoadingState'
import Modal from '../components/Modal'

const providers = [
  {
    key: 'google_fit_import', name: 'Google Fit', accept: '.csv,.zip',
    instructions: 'En Google Takeout, exporta tus datos de Fit. Selecciona el ZIP de Takeout o el CSV de métricas diarias.',
  },
  {
    key: 'garmin_import', name: 'Garmin Connect', accept: '.csv',
    instructions: 'En Garmin Connect web, entra en Actividades → Todas las actividades → Exportar CSV. Se importan las métricas disponibles de esas actividades.',
  },
  {
    key: 'apple_watch', name: 'Apple Watch', accept: '.xml,.zip',
    instructions: 'En tu iPhone, abre Salud, toca tu foto de perfil y elige Exportar todos los datos de salud. Selecciona el ZIP o export.xml. Solo se guardan los registros del reloj compatibles.',
  },
] as const

type FileProvider = typeof providers[number]
type ProviderKey = FileProvider['key'] | 'google_health'
type Metric = {
  id: number
  measured_at: string
  steps: number | null
  heart_rate: number | null
  calories: number | null
}
type Connection = { id: number; provider: ProviderKey; connected_at: string; metrics: Metric[] }
type Feedback = { kind: 'success' | 'error'; message: string }

const count = new Intl.NumberFormat('es-MX')
const calendar = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium', timeZone: 'UTC' })
const displayDay = (date: string) => calendar.format(new Date(date.slice(0, 10) + 'T12:00:00Z'))
const stat = (value: number | null) => value === null ? '—' : count.format(value)

function History({ connection }: { connection?: Connection }) {
  if (!connection?.metrics.length) return null
  return <ul className="device-days">
    {connection.metrics.map(metric => <li key={metric.id}>
      <time dateTime={metric.measured_at.slice(0, 10)}>{displayDay(metric.measured_at)}</time>
      <span>{stat(metric.steps)} pasos</span>
      {metric.calories !== null && <span>{stat(metric.calories)} kcal</span>}
      {metric.heart_rate !== null && <span>{stat(metric.heart_rate)} lpm prom.</span>}
    </li>)}
  </ul>
}

function ImportDialog({ provider, onClose, onDone }: { provider: FileProvider; onClose: () => void; onDone: (days: number) => void }) {
  const [file, setFile] = useState<File | null>(null)
  const upload = useMutation({
    mutationFn: (selected: File) => {
      const body = new FormData()
      body.append('provider', provider.key)
      body.append('file', selected)
      return api<{ days: number }>('/wearables/import', { method: 'POST', body })
    },
    onSuccess: result => onDone(result.days),
  })
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (file && !upload.isPending) upload.mutate(file)
  }

  return <Modal title={'Importar de ' + provider.name} onClose={() => { if (!upload.isPending) onClose() }}>
    <form className="stack-form" onSubmit={submit}>
      <p className="muted">{provider.instructions}</p>
      <p className="muted">GymCore guarda resúmenes diarios de pasos, calorías y pulso disponibles de los últimos 365 días. Los archivos pueden pesar hasta 50 MB.</p>
      <label>Archivo de actividad<input required type="file" accept={provider.accept} onChange={event => {
        setFile(event.target.files?.[0] ?? null)
        upload.reset()
      }}/></label>
      {file && file.size > 50 * 1024 * 1024 && <p className="error-text" role="alert">El archivo supera los 50 MB.</p>}
      {upload.error && <p className="error-text" role="alert">{upload.error.message}</p>}
      <button className="primary-button full" disabled={!file || upload.isPending || file.size > 50 * 1024 * 1024}>
        {upload.isPending ? 'Importando…' : 'Importar actividad'}
      </button>
    </form>
  </Modal>
}

export const googleHealthCallback = '/wearables/google-health/callback'

export default function WearablesPage() {
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const [feedback, setFeedback] = useState<Feedback | null>(null)
  const [importing, setImporting] = useState<FileProvider | null>(null)
  const [removing, setRemoving] = useState<{ key: ProviderKey; name: string } | null>(null)
  const handledCallback = useRef(false)
  const devices = useQuery({
    queryKey: ['wearables'],
    queryFn: () => api<{ data: Connection[]; google_health_available: boolean }>('/wearables'),
  })

  function changed(message: string) {
    setFeedback({ kind: 'success', message })
    void queryClient.invalidateQueries({ queryKey: ['wearables'] })
  }

  const authorize = useMutation({
    mutationFn: () => post<{ url: string }>('/wearables/google-health/authorize'),
    onSuccess: result => window.location.assign(result.url),
    onError: error => setFeedback({ kind: 'error', message: error.message }),
  })
  const { mutate: complete, isPending: authorizing } = useMutation({
    mutationFn: (parameters: { code: string; state: string }) =>
      post<{ message: string }>('/wearables/google-health/complete', parameters),
    onSuccess: result => changed(result.message),
    onError: error => setFeedback({ kind: 'error', message: error.message }),
  })
  const sync = useMutation({
    mutationFn: () => post<{ days: number }>('/wearables/google-health/sync'),
    onSuccess: result => changed(result.days ? 'Días sincronizados: ' + result.days + '.' : 'Google Health todavía no tiene pasos para este periodo.'),
    onError: error => setFeedback({ kind: 'error', message: error.message }),
  })
  const remove = useMutation({
    mutationFn: (provider: ProviderKey) => api<{ message: string }>('/wearables/' + provider, { method: 'DELETE' }),
    onSuccess: result => {
      setRemoving(null)
      changed(result.message)
    },
  })

  useEffect(() => {
    if (window.location.pathname !== googleHealthCallback || handledCallback.current) return
    handledCallback.current = true
    const query = new URLSearchParams(window.location.search)
    const code = query.get('code')
    const state = query.get('state')
    navigate('/app', { replace: true })
    if (code && state) complete({ code, state })
    else setFeedback({ kind: 'error', message: 'La conexión con Google Health se canceló.' })
  }, [complete, navigate])

  const google = devices.data?.data.find(connection => connection.provider === 'google_health')

  return <>
    <div className="page-title"><div>
      <h1>Dispositivos y actividad</h1><p className="muted">Consulta tu actividad de cada fuente en tu cuenta de socio.</p>
    </div></div>
    {feedback && <p className={feedback.kind === 'error' ? 'error-text' : 'success-note'}
      role={feedback.kind === 'error' ? 'alert' : 'status'}>{feedback.message}</p>}
    {devices.isPending && <LoadingState label="Cargando dispositivos"/>}
    {devices.isError && <div className="panel">
      <p className="error-text" role="alert">{devices.error.message}</p>
      <button className="secondary-button" onClick={() => void devices.refetch()}>Reintentar</button>
    </div>}
    {devices.data && <div className="device-grid">
      {providers.map(provider => {
        const connection = devices.data.data.find(item => item.provider === provider.key)
        return <section className="panel device-card" key={provider.key}>
          <header><Watch size={20} aria-hidden="true"/><h2>{provider.name}</h2></header>
          <p className="muted">{connection ? 'Última importación: ' + displayDay(connection.connected_at) : 'Importación desde archivo'}</p>
          <History connection={connection}/>
          <div className="device-actions">
            <button className="secondary-button" onClick={() => setImporting(provider)}><Upload size={16}/> Importar {provider.name}</button>
            {connection && <button className="text-action" onClick={() => {
              remove.reset()
              setRemoving({ key: provider.key, name: provider.name })
            }}>Quitar datos</button>}
          </div>
        </section>
      })}
      <section className="panel device-card">
        <header><Activity size={20} aria-hidden="true"/><h2>Google Health</h2></header>
        <p className="muted">{google ? 'Conectado' : 'Sincroniza los pasos de los últimos 30 días con tu autorización.'}</p>
        {!google && <p className="muted">Antes de conectar, vincula tu cuenta de Google en la app Google Health.</p>}
        {!devices.data.google_health_available && <p className="muted">La conexión requiere configuración de Google Cloud.</p>}
        <History connection={google}/>
        <div className="device-actions">
          <button className="secondary-button" disabled={!devices.data.google_health_available || authorize.isPending || authorizing || sync.isPending}
            onClick={() => authorize.mutate()}><Link2 size={16}/> {authorizing ? 'Conectando…' : google ? 'Volver a conectar' : 'Conectar Google Health'}</button>
          {google && <>
            <button className="primary-button" disabled={sync.isPending || !devices.data.google_health_available} onClick={() => sync.mutate()}>
              <RefreshCw size={16}/> {sync.isPending ? 'Sincronizando…' : 'Sincronizar pasos'}
            </button>
            <button className="text-action" onClick={() => {
              remove.reset()
              setRemoving({ key: 'google_health', name: 'Google Health' })
            }}>Desconectar</button>
          </>}
        </div>
      </section>
    </div>}
    {importing && <ImportDialog provider={importing} onClose={() => setImporting(null)} onDone={days => {
      changed('Días importados desde ' + importing.name + ': ' + days + '.')
      setImporting(null)
    }}/>}
    {removing && <Modal title={'Quitar ' + removing.name} onClose={() => { if (!remove.isPending) setRemoving(null) }}>
      <p className="muted">Se eliminarán las métricas de esta fuente guardadas en GymCore.</p>
      {remove.error && <p className="error-text" role="alert">{remove.error.message}</p>}
      <button className="primary-button full device-confirm" disabled={remove.isPending} onClick={() => remove.mutate(removing.key)}>
        {remove.isPending ? 'Quitando…' : 'Quitar datos de GymCore'}
      </button>
    </Modal>}
  </>
}
