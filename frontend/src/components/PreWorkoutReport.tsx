import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { CircleAlert, HeartPulse } from 'lucide-react'
import { post } from '../api/client'
import BodyMap from './BodyMap'
import Modal from './Modal'

type State = 'energetic' | 'tired' | 'pain'

const zones = [
  ['neck', 'Cuello'], ['shoulders', 'Hombros'], ['chest', 'Pecho'], ['arms', 'Brazos'],
  ['lower_back', 'Espalda baja'], ['knees', 'Rodillas'], ['legs', 'Piernas'],
] as const

export default function PreWorkoutReport() {
  const queryClient = useQueryClient()
  const [state, setState] = useState<State | null>(null)
  const [selected, setSelected] = useState<string[]>([])
  const [intensity, setIntensity] = useState(3)
  const [sent, setSent] = useState(false)
  const submit = useMutation({
    mutationFn: () => post('/health/pre-workout', {
      state, pain_zones: state === 'pain' ? selected : [], pain_intensity: state === 'pain' ? intensity : 0,
    }),
    onSuccess: () => {
      setState(null)
      setSent(true)
      void queryClient.invalidateQueries({ queryKey: ['dashboard'] })
    },
  })

  function open(next: State) {
    submit.reset()
    setSelected([])
    setIntensity(3)
    setSent(false)
    setState(next)
  }

  return <>
    <div className="preworkout-actions">
      <button className="secondary-button" onClick={() => open('energetic')}><HeartPulse size={16}/> Estado pre-entreno</button>
      <button className="secondary-button" onClick={() => open('pain')}><CircleAlert size={16}/> Reportar dolor</button>
    </div>
    {sent && <p className="success-note" role="status">Reporte enviado.</p>}
    {state && <Modal title="¿Cómo te sientes hoy?" onClose={() => { if (!submit.isPending) setState(null) }}>
      <div className="mood-options" role="group" aria-label="Estado físico">
        {([['energetic', 'Energético'], ['tired', 'Cansado'], ['pain', 'Con dolor']] as const).map(([value, label]) =>
          <button key={value} className={state === value ? 'selected' : ''} aria-pressed={state === value}
            onClick={() => setState(value)}>{label}</button>)}
      </div>
      {state === 'pain' && <>
        <p className="muted">Selecciona las zonas con molestia.</p>
        <div className="pain-zones" role="group" aria-label="Zonas de dolor">
          {zones.map(([id, label]) => {
            const active = selected.includes(id)
            return <button className="secondary-button" key={id} aria-pressed={active} onClick={() => {
              setSelected(current => active ? current.filter(zone => zone !== id) : [...current, id])
            }}>{label}</button>
          })}
        </div>
        <BodyMap selected={selected}/>
        <label>Intensidad del dolor: {intensity}/10
          <input type="range" min="1" max="10" value={intensity} onChange={event => setIntensity(Number(event.target.value))}/>
        </label>
      </>}
      {submit.error && <p className="error-text" role="alert">{submit.error.message}</p>}
      <button className="primary-button full" disabled={submit.isPending || (state === 'pain' && selected.length === 0)}
        onClick={() => submit.mutate()}>{submit.isPending ? 'Guardando…' : 'Guardar reporte'}</button>
    </Modal>}
  </>
}
