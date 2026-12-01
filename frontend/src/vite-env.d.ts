/// <reference types="vite/client" />
interface ImportMetaEnv { readonly VITE_API_URL: string; readonly VITE_DEMO_AUTH_ENABLED: string; readonly VITE_GOOGLE_CLIENT_ID: string; readonly VITE_MERCADOPAGO_PUBLIC_KEY: string; readonly VITE_GOOGLE_PAY_ENVIRONMENT: 'TEST' | 'PRODUCTION'; readonly VITE_PAYMENT_SANDBOX_FALLBACK: string }
interface ImportMeta { readonly env: ImportMetaEnv }
