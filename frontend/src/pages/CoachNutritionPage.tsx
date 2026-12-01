import { useRef, useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus, X } from 'lucide-react'
import { api, post, put } from '../api/client'
import LoadingState from '../components/LoadingState'
import Modal from '../components/Modal'
import type { NutritionMeal, NutritionPlan, Paginated, User } from '../types'

type MealDraft = { key: number; name: string; meal_time: string; description: string } &
  Record<'calories' | 'protein_g' | 'carbs_g' | 'fats_g', string>

const macros = [
  ['protein_g', 'Proteína (g)'],
  ['carbs_g', 'Carbohidratos (g)'],
  ['fats_g', 'Grasas (g)'],
] as const

const emptyMeal = (key: number): MealDraft => ({
  key, name: '', meal_time: '', description: '', calories: '', protein_g: '', carbs_g: '', fats_g: '',
})

function MealEditor({ meal, index, update, remove }: {
  meal: MealDraft
  index: number
  update: (patch: Partial<MealDraft>) => void
  remove?: () => void
}) {
  return <fieldset className="meal-editor">
    <legend>Comida {index + 1}</legend>
    <div className="form-grid">
      <label>Nombre de la comida<input required maxLength={150} value={meal.name} onChange={e => update({ name: e.target.value })}/></label>
      <label>Hora<input type="time" value={meal.meal_time} onChange={e => update({ meal_time: e.target.value })}/></label>
      <label className="span-two">Alimentos y porciones<textarea rows={2} maxLength={2500}
        value={meal.description} onChange={e => update({ description: e.target.value })}/></label>
      <label>Calorías (kcal)<input type="number" min="0" max="10000" placeholder="0"
        value={meal.calories} onChange={e => update({ calories: e.target.value })}/></label>
      {macros.map(([field, label]) => <label key={field}>{label}
        <input type="number" min="0" max="10000" step="0.01" placeholder="0"
          value={meal[field]} onChange={e => update({ [field]: e.target.value })}/>
      </label>)}
    </div>
    {remove && <button className="text-action" type="button" onClick={remove}><X size={16}/> Quitar comida {index + 1}</button>}
  </fieldset>
}

function asDraft(meal: NutritionMeal): MealDraft {
  return {
    key: meal.id, name: meal.name, meal_time: meal.meal_time?.slice(0, 5) ?? '', description: meal.description ?? '',
    calories: String(meal.calories), protein_g: String(meal.protein_g), carbs_g: String(meal.carbs_g), fats_g: String(meal.fats_g),
  }
}

function NutritionForm({ plan, onClose, onSaved }: {
  plan: NutritionPlan | null
  onClose: () => void
  onSaved: (plan: NutritionPlan) => void
}) {
  const [search, setSearch] = useState('')
  const [student, setStudent] = useState<NutritionPlan['client']>(plan?.client)
  const [values, setValues] = useState({
    name: plan?.name ?? '', daily_calories: String(plan?.daily_calories ?? ''),
    protein_g: String(plan?.protein_g ?? ''), carbs_g: String(plan?.carbs_g ?? ''), fats_g: String(plan?.fats_g ?? ''),
    hydration_ml: String(plan?.hydration_ml ?? ''), supplement_notes: plan?.supplement_notes ?? '',
  })
  const nextMealKey = useRef(-1)
  const [meals, setMeals] = useState(() => plan?.meals.length ? plan.meals.map(asDraft) : [emptyMeal(0)])
  const students = useQuery({
    queryKey: ['nutrition-students', search.trim()],
    queryFn: () => api<{ data: Paginated<User> }>('/coach/clients?' + new URLSearchParams({ search: search.trim() })),
  })
  const options = students.data?.data.data ?? []
  const visibleOptions = student && !options.some(option => option.id === student.id) ? [student, ...options] : options
  const save = useMutation({
    mutationFn: (payload: unknown) => plan
      ? put<{ plan: NutritionPlan }>('/coach/nutrition/' + plan.id, payload)
      : post<{ plan: NutritionPlan }>('/coach/nutrition', payload),
    onSuccess: ({ plan }) => onSaved(plan),
  })
  const assign = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    if (!student || save.isPending) return
    save.mutate({
      ...values, client_id: student.id,
      daily_calories: Number(values.daily_calories), hydration_ml: Number(values.hydration_ml),
      protein_g: Number(values.protein_g), carbs_g: Number(values.carbs_g), fats_g: Number(values.fats_g),
      meals: meals.map(meal => ({
        name: meal.name, meal_time: meal.meal_time || null, description: meal.description || null,
        calories: Number(meal.calories), protein_g: Number(meal.protein_g), carbs_g: Number(meal.carbs_g), fats_g: Number(meal.fats_g),
      })),
    })
  }

  return <Modal title={plan ? 'Editar plan alimenticio' : 'Nuevo plan alimenticio'} onClose={() => {
    if (!save.isPending) onClose()
  }}>
    <form className="stack-form" onSubmit={assign}>
      <label>Nombre del plan<input required maxLength={150} value={values.name}
        onChange={e => setValues(current => ({ ...current, name: e.target.value }))}/></label>
      <label>Buscar alumno<input type="search" value={search} onChange={e => setSearch(e.target.value)}/></label>
      <label>Alumno<select required value={student?.id ?? ''} onChange={e => {
        setStudent(visibleOptions.find(option => option.id === Number(e.target.value)))
      }}>
        <option value="">{students.isPending ? 'Cargando alumnos…' : 'Selecciona un alumno'}</option>
        {visibleOptions.map(option => <option key={option.id} value={option.id}>{option.name} · {option.email}</option>)}
      </select></label>
      {students.isError && <button type="button" className="secondary-button" onClick={() => void students.refetch()}>Reintentar búsqueda</button>}
      <fieldset className="meal-editor">
        <legend>Metas diarias</legend>
        <div className="form-grid">
          <label>Calorías (kcal)<input required type="number" min="500" max="10000" value={values.daily_calories}
            onChange={e => setValues(current => ({ ...current, daily_calories: e.target.value }))}/></label>
          <label>Hidratación (ml)<input required type="number" min="0" max="20000" value={values.hydration_ml}
            onChange={e => setValues(current => ({ ...current, hydration_ml: e.target.value }))}/></label>
          {macros.map(([field, label]) => <label key={field}>{label}
            <input required type="number" min="0" max="10000" step="0.01"
              value={values[field]} onChange={e => setValues(current => ({ ...current, [field]: e.target.value }))}/>
          </label>)}
        </div>
      </fieldset>
      <label>Notas del coach<textarea rows={2} maxLength={2500} value={values.supplement_notes}
        onChange={e => setValues(current => ({ ...current, supplement_notes: e.target.value }))}/></label>
      {meals.map((meal, index) => <MealEditor key={meal.key} meal={meal} index={index}
        update={patch => setMeals(current => current.map(row => row.key === meal.key ? { ...row, ...patch } : row))}
        remove={meals.length > 1 ? () => setMeals(current => current.filter(row => row.key !== meal.key)) : undefined}/>)}
      <button type="button" className="secondary-button full" disabled={meals.length >= 20} onClick={() => {
        const key = nextMealKey.current--
        setMeals(current => [...current, emptyMeal(key)])
      }}><Plus size={16}/> Agregar comida</button>
      {save.error && <p className="error-text" role="alert">{save.error.message}</p>}
      <button className="primary-button full" disabled={save.isPending || !student}>
        {save.isPending ? 'Guardando…' : plan ? 'Guardar cambios' : 'Asignar plan'}
      </button>
    </form>
  </Modal>
}

export default function CoachNutritionPage() {
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [editor, setEditor] = useState<{ plan: NutritionPlan | null } | null>(null)
  const [message, setMessage] = useState('')
  const plans = useQuery({
    queryKey: ['coach-nutrition', page],
    queryFn: () => api<{ data: Paginated<NutritionPlan> }>('/coach/nutrition?page=' + page),
  })
  const result = plans.data?.data

  return <>
    <div className="page-title">
      <div><h1>Planes alimenticios</h1><p className="muted">Asigna comidas, horarios y metas diarias a tus alumnos.</p></div>
      <button className="primary-button" onClick={() => setEditor({ plan: null })}><Plus size={16}/> Nuevo plan</button>
    </div>
    {message && <p className="success-note" role="status">{message}</p>}
    {plans.isPending && <LoadingState label="Cargando planes alimenticios"/>}
    {plans.isError && <div className="panel">
      <p className="error-text" role="alert">{plans.error.message}</p>
      <button className="secondary-button" onClick={() => void plans.refetch()}>Reintentar</button>
    </div>}
    {result?.data.length === 0 && <p className="panel muted">Tus planes aparecerán aquí cuando asignes el primero.</p>}
    <div className="nutrition-card-grid">{result?.data.map(plan => <article className="panel nutrition-plan-card" key={plan.id}>
      <h2>{plan.name}</h2>
      <p className="muted">{plan.client?.name} · {plan.meals.length} {plan.meals.length === 1 ? 'comida' : 'comidas'}</p>
      <button className="secondary-button" aria-label={'Editar ' + plan.name} onClick={() => setEditor({ plan })}>Editar plan</button>
    </article>)}</div>
    {result && result.last_page > 1 && <div className="inline-actions student-pagination">
      <button className="secondary-button" disabled={page === 1} onClick={() => setPage(page - 1)}>Anterior</button>
      <span>Página {page} de {result.last_page}</span>
      <button className="secondary-button" disabled={page >= result.last_page} onClick={() => setPage(page + 1)}>Siguiente</button>
    </div>}
    {editor && <NutritionForm plan={editor.plan} onClose={() => setEditor(null)} onSaved={plan => {
      setMessage('Se guardó ' + plan.name + ' para ' + plan.client?.name + '.')
      setEditor(null)
      setPage(1)
      void queryClient.invalidateQueries({ queryKey: ['coach-nutrition'] })
      void queryClient.invalidateQueries({ queryKey: ['my-nutrition'] })
    }}/>}
  </>
}
