import { useAuth } from '../store/auth'
import type { ApiError } from '../types'
const configuredBase = (import.meta.env.VITE_API_URL || 'http://127.0.0.1:8000/api').replace(/\/$/, '')
const localApi = import.meta.env.DEV && /^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?\/api$/.test(configuredBase)
const BASE = localApi ? '/api' : configuredBase
let pendingCsrf: Promise<string> | undefined

function getCsrfToken(): Promise<string> {
 pendingCsrf ??= fetchCsrfToken().finally(() => { pendingCsrf = undefined })
 return pendingCsrf
}

async function fetchCsrfToken(): Promise<string> {
 const response = await fetch('/sanctum/csrf-cookie', { headers: { Accept: 'application/json' } })
 if (!response.ok) throw new Error('No se pudo preparar la sesión')
 const cookie = document.cookie.split('; ').find(entry => entry.startsWith('XSRF-TOKEN='))
 if (!cookie) throw new Error('No se pudo obtener el token CSRF')
 return decodeURIComponent(cookie.slice('XSRF-TOKEN='.length))
}
export async function api<T>(path:string,init:RequestInit={}):Promise<T>{
 const token=useAuth.getState().token
 const headers=new Headers(init.headers)
 headers.set('Accept','application/json')
 if(init.body&&!(init.body instanceof FormData)&&!headers.has('Content-Type'))headers.set('Content-Type','application/json')
 if(BASE === '/api' && !['GET','HEAD','OPTIONS'].includes((init.method ?? 'GET').toUpperCase())) headers.set('X-XSRF-TOKEN', await getCsrfToken())
 if(token)headers.set('Authorization',`Bearer ${token}`)
 const response=await fetch(`${BASE}${path.startsWith('/')?path:`/${path}`}`,{...init,headers})
 const data=await response.json().catch(()=>({message:`Respuesta no válida (${response.status})`})) as T|ApiError
 if(!response.ok){const error=data as ApiError;throw new Error(Object.values(error.errors ?? {})[0]?.[0] || error.message||`Error HTTP ${response.status}`)}
 return data as T
}
export const post=<T>(path:string,body?:unknown)=>api<T>(path,{method:'POST',body:body===undefined?undefined:JSON.stringify(body)})
export const put=<T>(path:string,body:unknown)=>api<T>(path,{method:'PUT',body:JSON.stringify(body)})
