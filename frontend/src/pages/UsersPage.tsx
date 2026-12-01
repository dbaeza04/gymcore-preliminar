import { useState, type FormEvent } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus, Search } from 'lucide-react'
import { api, post, put } from '../api/client'
import Modal from '../components/Modal'
import { useAuth } from '../store/auth'
import type { Membership, MembershipPlan, Paginated, Role, User } from '../types'

type ReceptionUser = User & {
  current_membership: Membership | null
  renewal_base: Membership | null
  frozen_membership?: Membership | null
}

type MemberAction = { type: 'create' } | { type: 'membership'; user: ReceptionUser }


type StatusAction = { type: 'account'; user: ReceptionUser } |
  { type: 'membership'; user: ReceptionUser; membership: Membership }

const usersKey = ['admin-users']
const calendarDate = new Intl.DateTimeFormat('es-MX', { dateStyle: 'medium', timeZone: 'UTC' })
const formatDate = (date: string) => calendarDate.format(new Date(date))
const roles = { client: 'Socio', trainer: 'Coach', admin: 'Administrador' }

export default function UsersPage() {
  const queryClient = useQueryClient()
  const [page, setPage] = useState(1)
  const [searchText, setSearchText] = useState('')
  const [search, setSearch] = useState('')
  const [action, setAction] = useState<MemberAction | null>(null)
  const [planId, setPlanId] = useState('')
  const [roleEditor, setRoleEditor] = useState<User | null>(null)
  const [statusEditor, setStatusEditor] = useState<StatusAction | null>(null)
  const [selectedRole, setSelectedRole] = useState<Role>('client')
  const [message, setMessage] = useState('')
  const users = useQuery({
    queryKey: [...usersKey, search, page],
    queryFn: () => api<{ data: Paginated<ReceptionUser> }>(
      '/admin/users?' + new URLSearchParams({ search, page: String(page) }),
    ),
  })
  const plans = useQuery({
    queryKey: ['admin-membership-plans'],
    queryFn: () => api<{ data: MembershipPlan[] }>('/admin/membership-plans'),
    enabled: action?.type === 'membership',
  })
  const createMember = useMutation({
    mutationFn: (data: { name: string; email: string; password: string }) =>
      post<{ user: User }>('/admin/users', data),
    onSuccess: ({ user }) => {
      setMessage(user.name + ' fue dado de alta.')
      setSearchText(user.email)
      setSearch(user.email)
      setPage(1)
      openMembership({ ...user, current_membership: null, renewal_base: null })
      void queryClient.invalidateQueries({ queryKey: usersKey })
    },
  })
  const saveMembership = useMutation({
    mutationFn: ({ user, planId }: { user: ReceptionUser; planId: number }) =>
      post<{ membership: Membership }>('/admin/users/' + user.id + '/memberships', {
        membership_plan_id: planId,
        expected_membership_id: user.renewal_base?.id ?? null,
      }),
    onSuccess: ({ membership }) => {
      setAction(null)
      setMessage('Membresía registrada del ' + formatDate(membership.starts_at) + ' al ' + formatDate(membership.ends_at) + '.')
      void queryClient.invalidateQueries({ queryKey: usersKey })
      void queryClient.invalidateQueries({ queryKey: ['dashboard'] })
    },
    onError: () => { void queryClient.invalidateQueries({ queryKey: usersKey }) },
  })
  const editUser = useMutation({
    mutationFn: ({ id, changes }: { id: number; changes: Partial<User> }) =>
      put<{ user: User }>('/admin/users/' + id, changes),
    onSuccess: ({ user }, { changes }) => {
      if (changes.role && useAuth.getState().user?.id === user.id) {
        useAuth.getState().setUser(user)
        void queryClient.invalidateQueries({ queryKey: ['dashboard'] })
      }
      setMessage(changes.role ? 'Rol de ' + user.name + ' actualizado a ' + roles[user.role] + '.' : 'Usuario actualizado.')
      setRoleEditor(null)
      void queryClient.invalidateQueries({ queryKey: usersKey })
    },
  })

  const changeStatus = useMutation({
    mutationFn: (next: StatusAction) => next.type === 'account'
      ? put('/admin/users/' + next.user.id + '/access-state', { active: Boolean(next.user.disabled_at) })
      : put('/admin/users/' + next.user.id + '/memberships/' + next.membership.id, {
        status: next.membership.status === 'frozen' ? 'active' : 'frozen',
      }),
    onSuccess: () => {
      setStatusEditor(null)
      setMessage('Estado actualizado.')
      void queryClient.invalidateQueries({ queryKey: usersKey })
      void queryClient.invalidateQueries({ queryKey: ['dashboard'] })
    },
  })

  function openStatus(next: StatusAction) {
    changeStatus.reset()
    setStatusEditor(next)
  }

  function openMembership(user: ReceptionUser) {
    saveMembership.reset()
    setPlanId('')
    setAction({ type: 'membership', user })
  }

  function submitSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setSearch(searchText.trim())
    setPage(1)
  }

  function submitMember(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    createMember.mutate({
      name: String(form.get('name')),
      email: String(form.get('email')),
      password: String(form.get('password')),
    })
  }

  function changeRole(user: User) {
    editUser.reset()
    setSelectedRole(user.role)
    setRoleEditor(user)
  }

  const pageData = users.data?.data
  const activePlans = plans.data?.data.filter(plan => plan.is_active)
  const pending = createMember.isPending || saveMembership.isPending

  return <>
    <div className="page-title">
      <div>
        <h1>Usuarios</h1>
        <p className="muted">Da de alta a socios y gestiona sus membresías.</p>
      </div>
      <button className="primary-button" onClick={() => {
        createMember.reset()
        setAction({ type: 'create' })
      }}><Plus size={16}/> Nuevo socio</button>
    </div>
    {message && <p className="success-note" role="status">{message}</p>}
    {editUser.error && !roleEditor && <p className="error-text" role="alert">{editUser.error.message}</p>}
    <section className="panel">
      <form className="inline-actions" role="search" onSubmit={submitSearch}>
        <input type="search" aria-label="Nombre o correo del usuario" placeholder="Nombre o correo"
          maxLength={255} value={searchText} onChange={event => setSearchText(event.target.value)}/>
        <button className="secondary-button"><Search size={16}/> Buscar</button>
      </form>
      {users.isLoading && <p role="status">Cargando usuarios…</p>}
      {users.error && <p className="error-text" role="alert">{users.error.message}</p>}
      {pageData?.data.length === 0 && <p className="muted">No se encontraron usuarios.</p>}
      {pageData && pageData.data.length > 0 && <>
        <div className="table-wrap">
          <table>
            <thead><tr><th>Usuario</th><th>Rol</th><th>Membresía</th><th>Acciones</th></tr></thead>
            <tbody>{pageData.data.map(user => <tr key={user.id}>
              <td><div className="person-cell">
                <span className="avatar">{user.name.slice(0, 1)}</span>
                <span><b>{user.name}</b><small>{user.email}</small></span>
              </div></td>
              <td><span className="tag">{roles[user.role]}</span>{user.disabled_at && <div><small>Cuenta desactivada</small></div>}</td>
              <td>{user.role === 'client' ? <>
                {user.frozen_membership ? <div className="tag warning">Congelada</div> : user.current_membership
                  ? <div>{user.current_membership.plan.name} · hasta {formatDate(user.current_membership.ends_at)}</div>
                  : <div className="muted">Sin membresía vigente</div>}
                {user.renewal_base && user.renewal_base.id !== user.current_membership?.id &&
                  <small>Programada hasta {formatDate(user.renewal_base.ends_at)}</small>}
              </> : '—'}</td>
              <td><div className="inline-actions">
                {user.role === 'client' && <button className="primary-button compact-button"
                  onClick={() => openMembership(user)}>{user.renewal_base ? 'Renovar' : 'Activar'} membresía</button>}
                <button className="secondary-button compact-button" disabled={editUser.isPending}
                  onClick={() => changeRole(user)}>Cambiar rol</button>
                {Boolean(user.frozen_membership || user.current_membership) && user.role === 'client' &&
                  <button className="secondary-button compact-button" onClick={() => {
                    const membership = user.frozen_membership ?? user.current_membership
                    if (membership) openStatus({ type: 'membership', user, membership })
                  }}>{user.frozen_membership ? 'Reanudar' : 'Congelar'}</button>}
                {user.id !== useAuth.getState().user?.id && <button className="secondary-button compact-button"
                  onClick={() => openStatus({ type: 'account', user })}>{user.disabled_at ? 'Reactivar cuenta' : 'Desactivar cuenta'}</button>}
                {user.role === 'trainer' && user.coach_approval_status === 'pending' &&
                  <button className="primary-button compact-button" disabled={editUser.isPending}
                    onClick={() => editUser.mutate({ id: user.id, changes: { coach_approval_status: 'approved' } })}>Aprobar</button>}
              </div></td>
            </tr>)}</tbody>
          </table>
        </div>
        {pageData.last_page > 1 && <div className="inline-actions">
          <button className="secondary-button compact-button" disabled={page === 1} onClick={() => setPage(page - 1)}>Anterior</button>
          <span>Página {page} de {pageData.last_page}</span>
          <button className="secondary-button compact-button" disabled={page >= pageData.last_page} onClick={() => setPage(page + 1)}>Siguiente</button>
        </div>}
      </>}
    </section>
    {statusEditor && <Modal title={statusEditor.type === 'account'
      ? (statusEditor.user.disabled_at ? 'Reactivar ' : 'Desactivar ') + statusEditor.user.name
      : (statusEditor.membership.status === 'frozen' ? 'Reanudar' : 'Congelar') + ' membresía de ' + statusEditor.user.name}
      onClose={() => { if (!changeStatus.isPending) setStatusEditor(null) }}>
      <div className="stack-form">
        <p className="muted">{statusEditor.type === 'account'
          ? statusEditor.user.disabled_at ? 'El usuario podrá iniciar sesión nuevamente.' : 'Se cerrarán sus sesiones y se suspenderá su acceso.'
          : statusEditor.membership.status === 'frozen' ? 'Los días de pausa se sumarán al periodo activo y a las renovaciones programadas.'
            : 'Se suspenderá el acceso por membresía hasta que recepción reanude el periodo.'}</p>
        {changeStatus.error && <p className="error-text" role="alert">{changeStatus.error.message}</p>}
        <button className="primary-button full" disabled={changeStatus.isPending} onClick={() => changeStatus.mutate(statusEditor)}>
          {changeStatus.isPending ? 'Guardando…' : 'Confirmar cambio'}
        </button>
      </div>
    </Modal>}
    {roleEditor && <Modal title={'Cambiar rol de ' + roleEditor.name}
      onClose={() => { if (!editUser.isPending) setRoleEditor(null) }}>
      <form className="stack-form" onSubmit={event => {
        event.preventDefault()
        if (!editUser.isPending && roleEditor.role !== selectedRole) {
          editUser.mutate({ id: roleEditor.id, changes: { role: selectedRole } })
        }
      }}>
        <p className="muted">Rol actual: {roles[roleEditor.role]}</p>
        <label>Nuevo rol<select value={selectedRole} onChange={event => setSelectedRole(event.target.value as Role)}
          disabled={editUser.isPending}>
          {Object.entries(roles).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select></label>
        {selectedRole === 'trainer' && roleEditor.role !== 'trainer' &&
          <p className="muted">La cuenta quedará pendiente de aprobación como coach.</p>}
        {editUser.error && <p className="error-text" role="alert">{editUser.error.message}</p>}
        <div className="inline-actions">
          <button className="secondary-button" type="button" disabled={editUser.isPending} onClick={() => setRoleEditor(null)}>Cancelar</button>
          <button className="primary-button" disabled={editUser.isPending || selectedRole === roleEditor.role}>
            {editUser.isPending ? 'Guardando…' : 'Guardar rol'}
          </button>
        </div>
      </form>
    </Modal>}
    {action && <Modal title={action.type === 'create' ? 'Alta de socio' : 'Membresía de ' + action.user.name}
      onClose={() => { if (!pending) setAction(null) }}>
      {action.type === 'create' ? <form className="stack-form" onSubmit={submitMember}>
        <label>Nombre completo<input name="name" autoComplete="off" required maxLength={255}/></label>
        <label>Correo<input name="email" type="email" autoComplete="off" required maxLength={255}/></label>
        <label>Contraseña inicial<input name="password" type="password" autoComplete="new-password" required minLength={12} maxLength={72}/></label>
        {createMember.error && <p className="error-text" role="alert">{createMember.error.message}</p>}
        <button className="primary-button full" disabled={pending}>{pending ? 'Registrando…' : 'Dar de alta'}</button>
      </form> : <form className="stack-form" onSubmit={event => {
        event.preventDefault()
        saveMembership.mutate({ user: action.user, planId: Number(planId) })
      }}>
        <p className="muted">{action.user.renewal_base
          ? 'El nuevo periodo empieza al día siguiente de que termine el periodo registrado.'
          : 'La membresía empieza hoy.'} Este registro no genera un cobro.</p>
        <label>Plan<select required value={planId} onChange={event => setPlanId(event.target.value)}>
          <option value="">{plans.isLoading ? 'Cargando planes…' : 'Selecciona un plan'}</option>
          {activePlans?.map(plan => <option key={plan.id} value={plan.id}>{plan.name} · {plan.duration_days} días</option>)}
        </select></label>
        {activePlans?.length === 0 && <p className="muted">No hay planes activos.</p>}
        {(plans.error || saveMembership.error) && <p className="error-text" role="alert">{(plans.error ?? saveMembership.error)?.message}</p>}
        <button className="primary-button full" disabled={pending || !planId}>
          {pending ? 'Guardando…' : action.user.renewal_base ? 'Confirmar renovación' : 'Activar membresía'}
        </button>
      </form>}
    </Modal>}
  </>
}
