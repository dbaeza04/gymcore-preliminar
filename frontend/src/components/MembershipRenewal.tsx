import { useQuery, useMutation } from '@tanstack/react-query'
import { useState } from 'react'
import { api, post } from '../api/client'
import { useAuth } from '../store/auth'
import type { MembershipPlan } from '../types'
import Modal from './Modal'

type Subscription = {
  id: number
  membership_plan_id: number
  amount: string
  duration_days: number
  status: 'pending' | 'authorized' | 'paused'
  checkout_url: string | null
}

export default function MembershipRenewal({ plans }: { plans: MembershipPlan[] }) {
  const userId = useAuth(s => s.user?.id)
  const [selected, setSelected] = useState<number>(plans[0]?.id ?? 0)
  const [confirmation, setConfirmation] = useState<'start' | 'cancel' | null>(null)
  const { data, error, refetch } = useQuery({
    queryKey: ['membership-subscription', userId],
    queryFn: () => api<{ available: boolean; data: Subscription | null }>('/membership-subscription'),
    refetchInterval: query => query.state.data?.data?.status === 'pending' ? 15000 : false,
  })
  const subscription = data?.data
  const plan = plans.find(item => item.id === (subscription?.membership_plan_id ?? selected)) ?? plans[0]
  const amount = (value: number | string) =>
    new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(Number(value))
  const mutation = useMutation({
    mutationFn: async () => {
      if (confirmation === 'cancel' && subscription) {
        await api('/membership-subscription/' + subscription.id, { method: 'DELETE' })
        return
      }
      if (plan) {
        const result = await post<{ data: Subscription }>('/membership-subscription', { membership_plan_id: plan.id })
        if (result.data.checkout_url) window.location.assign(result.data.checkout_url)
      }
    },
    onSuccess: () => {
      setConfirmation(null)
      void refetch()
    },
    onError: () => void refetch(),
  })

  function confirm(action: 'start' | 'cancel') {
    mutation.reset()
    setConfirmation(action)
  }

  return <section className="panel stack-form" aria-labelledby="renewal-title">
    <h2 id="renewal-title">Renovación automática</h2>
    {error && <p role="alert" className="error-text">{error.message}</p>}
    {subscription ? <>
      <p>{plan?.id === subscription.membership_plan_id ? plan.name + ' · ' : ''}
        {amount(subscription.amount)} MXN cada {subscription.duration_days} días</p>
      <p role="status">{subscription.status === 'authorized' ? 'Renovación autorizada' : subscription.status === 'paused' ? 'Renovación pausada' : 'Pendiente de autorización en Mercado Pago'}</p>
      {subscription.status === 'pending' && <p className="muted">Tu membresía se activa cuando se confirme el primer cobro.</p>}
      {subscription.checkout_url ?
        <a className="primary-button" href={subscription.checkout_url}>Continuar en Mercado Pago</a>
        : subscription.status === 'pending' && data?.available && plan?.id === subscription.membership_plan_id &&
          <button className="primary-button" onClick={() => confirm('start')}>Reintentar autorización</button>}
      <button className="secondary-button" disabled={!data?.available} onClick={() => confirm('cancel')}>Cancelar renovación</button>
    </> : data?.available === false ? <p className="muted">La renovación automática requiere conectar Mercado Pago.</p>
      : data?.available && plan ? <>
        <label>Plan
          <select value={plan.id} onChange={event => setSelected(Number(event.target.value))}>
            {plans.map(item => <option value={item.id} key={item.id}>{item.name} · {amount(item.price)} MXN cada {item.duration_days} días</option>)}
          </select>
        </label>
        <button className="secondary-button" onClick={() => confirm('start')}>Configurar renovación</button>
      </> : null}
    {confirmation && <Modal title={confirmation === 'cancel' ? 'Cancelar renovación' : 'Autorizar renovación'} onClose={() => { if (!mutation.isPending) setConfirmation(null) }}>
      <div className="stack-form">
        {confirmation === 'cancel' ?
          <p>Se cancelarán los siguientes cobros. Conservas la vigencia que ya pagaste.</p> :
          <p>Autoriza en Mercado Pago un cobro de {amount(subscription?.amount ?? plan?.price ?? 0)} MXN cada {subscription?.duration_days ?? plan?.duration_days} días, hasta que canceles.</p>}
        {mutation.error && <p className="error-text" role="alert">{mutation.error.message}</p>}
        <button className="primary-button" disabled={mutation.isPending} onClick={() => mutation.mutate()}>
          {mutation.isPending ? 'Procesando…' : confirmation === 'cancel' ? 'Confirmar cancelación' : 'Ir a Mercado Pago'}
        </button>
      </div>
    </Modal>}
  </section>
}
