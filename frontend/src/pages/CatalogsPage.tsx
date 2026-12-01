import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { api, post, put } from '../api/client'
import Modal from '../components/Modal'
import LoadingState from '../components/LoadingState'

type Catalog = 'products' | 'membership-plans' | 'machines'
type Entry = { id: number; name: string; [field: string]: unknown }
type CatalogAction = { type: 'edit'; entry?: Entry } | { type: 'archive' | 'restore'; entry: Entry }
type Field = {
  key: string
  label: string
  input?: 'number' | 'date' | 'textarea' | 'select'
  required?: boolean
  min?: number
  max?: number
  step?: string
  defaultValue?: string
}

const catalogs = {
  products: 'Productos',
  'membership-plans': 'Planes de membresía',
  machines: 'Máquinas',
} satisfies Record<Catalog, string>

const machineStatuses = { operational: 'Operativa', maintenance: 'En mantenimiento', out_of_service: 'Fuera de servicio' }
const nameField: Field = { key: 'name', label: 'Nombre', required: true }
const priceField: Field = { key: 'price', label: 'Precio (MXN)', input: 'number', required: true, min: 0, max: 99999999.99, step: '0.01' }
const fields: Record<Catalog, Field[]> = {
  products: [
    nameField, { key: 'sku', label: 'SKU', required: true }, priceField,
    { key: 'stock', label: 'Stock disponible', input: 'number', required: true, min: 0, max: 4294967295, defaultValue: '0' },
    { key: 'min_stock', label: 'Stock mínimo', input: 'number', required: true, min: 0, max: 4294967295, defaultValue: '3' },
    { key: 'description', label: 'Descripción', input: 'textarea' },
  ],
  'membership-plans': [
    nameField, priceField, { key: 'duration_days', label: 'Duración (días)', input: 'number', required: true, min: 1, max: 36500 },
    { key: 'description', label: 'Descripción', input: 'textarea' },
    { key: 'benefits', label: 'Beneficios (uno por línea)', input: 'textarea' },
  ],
  machines: [
    nameField, { key: 'category', label: 'Categoría', required: true }, { key: 'serial_number', label: 'Número de serie' },
    { key: 'status', label: 'Estado operativo', input: 'select', required: true, defaultValue: 'operational' },
    { key: 'next_maintenance_at', label: 'Próximo mantenimiento', input: 'date' },
    { key: 'notes', label: 'Notas', input: 'textarea' },
  ],
}

const price = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' })
const newLabels = { products: 'Nuevo producto', 'membership-plans': 'Nuevo plan', machines: 'Nueva máquina' }

function archived(catalog: Catalog, entry: Entry) {
  return catalog === 'machines' ? Boolean(entry.archived_at) : entry.is_active === false
}

function entrySummary(catalog: Catalog, entry: Entry) {
  if (catalog === 'products') return 'SKU ' + entry.sku + ' · ' + price.format(Number(entry.price)) + ' · ' + entry.stock + ' en stock'
  if (catalog === 'membership-plans') return entry.duration_days + ' días · ' + price.format(Number(entry.price))
  const status = machineStatuses[entry.status as keyof typeof machineStatuses]
  return String(entry.category) + ' · ' + status + (entry.next_maintenance_at ? ' · Mantenimiento ' + String(entry.next_maintenance_at).slice(0, 10) : '')
}

function defaultValue(field: Field, entry?: Entry) {
  const value = entry?.[field.key]
  if (Array.isArray(value)) return value.join('\n')
  if (field.input === 'date' && value) return String(value).slice(0, 10)
  return value == null ? field.defaultValue ?? '' : String(value)
}

function CatalogForm({ catalog, entry, pending, onSubmit }: {
  catalog: Catalog
  entry?: Entry
  pending: boolean
  onSubmit: (payload: Record<string, unknown>) => void
}) {
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const values = Object.fromEntries(fields[catalog].map(field => {
      const raw = String(form.get(field.key) ?? '').trim()
      if (field.key === 'benefits') return [field.key, raw.split('\n').map(line => line.trim()).filter(Boolean)]
      return [field.key, field.input === 'number' ? Number(raw) : raw || null]
    }))
    if (entry && catalog === 'products') {
      const expected: Record<string, number> = {}
      for (const field of ['price', 'stock']) {
        if (values[field] === Number(entry[field])) delete values[field]
        else expected[field] = Number(entry[field])
      }
      values.expected = expected
    }
    onSubmit(values)
  }

  return <form className="stack-form" onSubmit={submit}>
    {fields[catalog].map(field => <label key={field.key}>{field.label}
      {field.input === 'textarea' ? <textarea rows={2} name={field.key} defaultValue={defaultValue(field, entry)}/>
        : field.input === 'select' ? <select name={field.key} defaultValue={defaultValue(field, entry)}>
          {Object.entries(machineStatuses).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select> : <input name={field.key} defaultValue={defaultValue(field, entry)} required={field.required}
          type={field.input ?? 'text'} min={field.min} max={field.max} step={field.step} maxLength={255}/>}
    </label>)}
    <button className="primary-button full" disabled={pending}>{pending ? 'Guardando…' : entry ? 'Guardar cambios' : 'Crear registro'}</button>
  </form>
}

export default function CatalogsPage() {
  const queryClient = useQueryClient()
  const [catalog, setCatalog] = useState<Catalog>('products')
  const [action, setAction] = useState<CatalogAction | null>(null)
  const [message, setMessage] = useState('')
  const base = '/admin/' + catalog
  const list = useQuery({
    queryKey: ['admin-catalogs', catalog],
    queryFn: () => api<{ data: Entry[] }>(base + (catalog === 'machines' ? '?include_archived=1' : '')),
  })
  const save = useMutation({
    mutationFn: (payload?: Record<string, unknown>) => {
      if (!action) throw Error('Abre un registro del catálogo.')
      if (action.type === 'edit') return action.entry ? put(base + '/' + action.entry.id, payload) : post(base, payload)
      const path = base + '/' + action.entry.id
      if (action.type === 'archive') return api(path, { method: 'DELETE' })
      return catalog === 'machines' ? post(path + '/restore') : put(path, { is_active: true })
    },
    onSuccess: () => {
      setMessage(action?.type === 'archive' ? 'Registro archivado.' : action?.type === 'restore' ? 'Registro restaurado.' : 'Registro guardado.')
      setAction(null)
      for (const key of ['admin-catalogs', 'products', 'machines', 'plans', 'admin-membership-plans', 'dashboard']) {
        void queryClient.invalidateQueries({ queryKey: [key] })
      }
    },
    onError: () => { void list.refetch() },
  })

  function open(next: CatalogAction) {
    save.reset()
    setMessage('')
    setAction(next)
  }

  return <>
    <div className="page-title">
      <div><h1>Catálogos del gimnasio</h1><p className="muted">Gestiona los productos, planes y máquinas de la operación.</p></div>
      <button className="primary-button" onClick={() => open({ type: 'edit' })}><Plus size={17}/> {newLabels[catalog]}</button>
    </div>
    <section className="panel">
      <div className="segmented inline-actions" role="group" aria-label="Catálogo">
        {(Object.entries(catalogs) as [Catalog, string][]).map(([key, label]) =>
          <button key={key} className={catalog === key ? 'selected' : ''} aria-pressed={catalog === key} onClick={() => {
            setCatalog(key)
            setMessage('')
          }}>{label}</button>)}
      </div>
      {message && <p className="success-note" role="status">{message}</p>}
      {list.isPending && <LoadingState label="Cargando catálogo"/>}
      {list.isError && <p className="error-text" role="alert">{list.error.message}</p>}
      {list.data?.data.length === 0 && <p className="muted">Todavía no hay registros en este catálogo.</p>}
      <ul className="admin-catalog-list">{list.data?.data.map(entry => {
        const inactive = archived(catalog, entry)
        return <li key={entry.id} className="admin-catalog-row">
          <div><b>{entry.name}</b><small>{entrySummary(catalog, entry)}</small></div>
          <span className={'tag' + (inactive ? '' : ' success')}>{inactive ? 'Archivado' : 'Activo'}</span>
          <div className="inline-actions">
            <button className="secondary-button" aria-label={'Editar ' + entry.name} onClick={() => open({ type: 'edit', entry })}>Editar</button>
            <button className="secondary-button" aria-label={(inactive ? 'Restaurar ' : 'Archivar ') + entry.name}
              onClick={() => open({ type: inactive ? 'restore' : 'archive', entry })}>{inactive ? 'Restaurar' : 'Archivar'}</button>
          </div>
        </li>
      })}</ul>
    </section>
    {action && <Modal title={action.type === 'edit' ? action.entry ? 'Editar ' + action.entry.name : newLabels[catalog]
      : (action.type === 'archive' ? 'Archivar ' : 'Restaurar ') + action.entry.name}
      onClose={() => { if (!save.isPending) setAction(null) }}>
      {save.error && <p className="error-text" role="alert">{save.error.message}</p>}
      {action.type === 'edit' ? <CatalogForm catalog={catalog} entry={action.entry} pending={save.isPending} onSubmit={save.mutate}/>
        : <div className="stack-form">
          <p className="muted">{action.type === 'archive'
            ? 'El registro saldrá del catálogo activo. Sus operaciones anteriores quedarán en el historial.'
            : 'El registro volverá al catálogo activo.'}</p>
          <button className="primary-button full" disabled={save.isPending} onClick={() => save.mutate(undefined)}>
            {action.type === 'archive' ? 'Confirmar archivo' : 'Confirmar restauración'}
          </button>
        </div>}
    </Modal>}
  </>
}
