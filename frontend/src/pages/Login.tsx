import { useState, type FormEvent } from 'react'
import { motion } from 'framer-motion'
import { Activity } from 'lucide-react'
import { GoogleLogin } from '@react-oauth/google'
import { post } from '../api/client'
import { useAuth } from '../store/auth'
import type { User } from '../types'

interface LoginResult { token: string; user: User; onboarding_required: boolean }

const demo = import.meta.env.VITE_DEMO_AUTH_ENABLED === 'true'
const demoAccounts = [
  { label: 'Administración', email: 'admin@gymcore.local', password: 'Admin123!' },
  { label: 'Coach', email: 'laura@gymcore.local', password: 'Coach123!' },
  { label: 'Socio', email: 'cliente1@gymcore.local', password: 'Cliente123!' },
]

export default function Login({ onLogin }: { onLogin: () => void }) {
  const [email, setEmail] = useState(demo ? demoAccounts[0].email : '')
  const [password, setPassword] = useState(demo ? demoAccounts[0].password : '')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [registering, setRegistering] = useState(false)
  const [name, setName] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const setSession = useAuth(state => state.setSession)

  async function authenticate(path: string, data: Record<string, string>) {
    setBusy(true)
    setError('')
    try {
      const result = await post<LoginResult>(path, data)
      setSession(result.token, result.user)
      onLogin()
    } catch (error) {
      setError(error instanceof Error ? error.message : 'No se pudo iniciar sesión')
    } finally {
      setBusy(false)
    }
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (registering) {
      void authenticate('/auth/register', { name, email, password, password_confirmation: confirmation })
    } else {
      void authenticate('/auth/login', { email, password })
    }
  }

  return <main className="login-page">
    <motion.section className="login-panel" initial={{ opacity: 0 }} animate={{ opacity: 1 }}>
      <header className="login-heading">
        <span className="brand-mark"><Activity size={28} aria-hidden="true"/></span>
        <h1>GymCore</h1>
        <p className="muted">{registering ? 'Crea tu cuenta de socio' : 'Accede a tu cuenta'}</p>
      </header>
      <form className="login-form" onSubmit={submit}>
        {registering && <label>Nombre completo<input autoComplete="name" required maxLength={255} value={name}
          onChange={event => setName(event.target.value)}/></label>}
        <label>Correo electrónico
          <input type="email" autoComplete="username" placeholder="correo@ejemplo.com" required
            value={email} onChange={event => setEmail(event.target.value)}/>
        </label>
        <label>Contraseña
          <input type="password" autoComplete={registering ? 'new-password' : 'current-password'} required minLength={registering ? 12 : undefined}
            value={password} onChange={event => setPassword(event.target.value)}/>
        </label>

      {registering && <>
        <label>Confirmar contraseña
          <input type="password" autoComplete="new-password" required value={confirmation}
            onChange={event => setConfirmation(event.target.value)}/>
        </label>
        <p className="muted">La contraseña debe tener al menos 12 caracteres.</p>
      </>}
      {error && <p className="error-text" role="alert">{error}</p>}
      <button className="primary-button full" disabled={busy}>
        {busy ? 'Validando…' : registering ? 'Registrar cuenta' : 'Iniciar sesión'}
      </button>
      <button className="text-action" type="button" disabled={busy} onClick={() => {
        setRegistering(!registering)
        setEmail('')
        setPassword('')
        setConfirmation('')
        setError('')
      }}>{registering ? 'Volver a iniciar sesión' : 'Crear cuenta'}</button>
      </form>
      {!registering && import.meta.env.VITE_GOOGLE_CLIENT_ID && <div className="login-google">
        <div className="login-divider"><span>o continúa con Google</span></div>
        <GoogleLogin onSuccess={response => {
          if (response.credential) void authenticate('/auth/google', { credential: response.credential })
        }} onError={() => setError('No se completó el acceso con Google')} useOneTap={false}/>
      </div>}
      {!registering && demo && <div className="login-demo">
        <p className="muted">Cuentas de prueba</p>
        <div className="login-demo-options">{demoAccounts.map(account =>
          <button type="button" className="secondary-button" key={account.email} disabled={busy} onClick={() => {
            setEmail(account.email)
            setPassword(account.password)
            setError('')
          }}>{account.label}</button>
        )}</div>
      </div>}
    </motion.section>
  </main>
}
