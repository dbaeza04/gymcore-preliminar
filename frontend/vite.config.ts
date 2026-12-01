import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), ['VITE_', 'GYMCORE_API_PROXY_TARGET'])
  const apiUrl = new URL(env.VITE_API_URL || 'http://127.0.0.1:8000/api', 'http://vite.local')
  const localBackend = ['localhost', '127.0.0.1'].includes(apiUrl.hostname) &&
    apiUrl.pathname.replace(/\/$/, '') === '/api'
  const target = env.GYMCORE_API_PROXY_TARGET || (localBackend ? apiUrl.origin : undefined)
  const proxy = target ? { '/api': target, '/sanctum': target } : undefined

  return {
    plugins: [react(), tailwindcss()],
    server: { port: 5173, strictPort: true, proxy },
    preview: { port: 4173, proxy },
  }
})
