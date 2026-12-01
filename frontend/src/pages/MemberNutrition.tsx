import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Apple } from 'lucide-react'
import { api } from '../api/client'
import LoadingState from '../components/LoadingState'
import type { NutritionPlan } from '../types'

export default function MemberNutrition() {
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const plans = useQuery({ queryKey: ['my-nutrition'], queryFn: () => api<{ data: NutritionPlan[] }>('/my/nutrition') })

  if (plans.isPending) return <LoadingState label="Cargando plan alimenticio"/>
  if (plans.isError) return <div className="panel">
    <p className="error-text" role="alert">{plans.error.message}</p>
    <button className="secondary-button" onClick={() => void plans.refetch()}>Reintentar</button>
  </div>
  const plan = plans.data.data.find(item => item.id === selectedId) ?? plans.data.data[0]
  if (!plan) return <p className="panel muted">Aún no tienes un plan alimenticio asignado.</p>

  return <>
    {plans.data.data.length > 1 && <label className="nutrition-selector">Plan alimenticio
      <select value={plan.id} onChange={event => setSelectedId(Number(event.target.value))}>
        {plans.data.data.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
      </select>
    </label>}
    <div className="nutrition-grid">
      <section className="panel nutrition-overview">
        <h2>{plan.name}</h2>
        <strong className="calories-number">{plan.daily_calories}<small> kcal al día</small></strong>
        <div className="macro-grid">
          <div><b>{Number(plan.protein_g)} g</b><small>Proteína</small></div>
          <div><b>{Number(plan.carbs_g)} g</b><small>Carbohidratos</small></div>
          <div><b>{Number(plan.fats_g)} g</b><small>Grasas</small></div>
        </div>
        <p className="muted">Hidratación diaria: {plan.hydration_ml} ml</p>
        {plan.supplement_notes && <div className="nutrition-notes"><h3>Notas del coach</h3><p>{plan.supplement_notes}</p></div>}
      </section>
      <section className="panel">
        <h2>Comidas del día</h2>
        {plan.meals.map(meal => <article className="meal-summary" key={meal.id}>
          <div className="meal-summary-header">
            <Apple size={18} aria-hidden="true"/>
            <h3>{meal.name}</h3>
            {meal.meal_time && <time>{meal.meal_time.slice(0, 5)}</time>}
          </div>
          {meal.description && <p>{meal.description}</p>}
          <small>{meal.calories} kcal · {Number(meal.protein_g)} g proteína · {Number(meal.carbs_g)} g carbohidratos · {Number(meal.fats_g)} g grasas</small>
        </article>)}
      </section>
    </div>
  </>
}
