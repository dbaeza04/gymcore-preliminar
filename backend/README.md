# GymCore — API Laravel

## Requisitos
- PHP 8.3+ con PDO y el driver elegido (pdo_mysql, pdo_pgsql o pdo_sqlite), Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, Session, Tokenizer y XML. BCMath es recomendable para importes.
- Composer 2.7+.
- MySQL 8+ o PostgreSQL 15+. Para pruebas rápidas también se puede usar SQLite.
- Node.js 20.19+ o 22.12+ y npm para el frontend.

## Instalación local
```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
# Crear previamente la base de datos gymcore y configurar DB_* en .env
php artisan migrate:fresh --seed
php artisan serve --host=127.0.0.1 --port=8000
```

Para SQLite: crear `database/database.sqlite`, establecer `DB_CONNECTION=sqlite` y `DB_DATABASE=/ruta/absoluta/backend/database/database.sqlite`.

## Usuarios de prueba
| Rol | Correo | Contraseña |
|---|---|---|
| Admin | admin@gymcore.local | Admin123! |
| Coaches | laura@gymcore.local / carlos@gymcore.local / sofia@gymcore.local | Coach123! |
| Clientes | cliente1@gymcore.local ... cliente10@gymcore.local | Cliente123! |

## API
La API vive en `/api`; `GET /api/health` es público. El resto de endpoints protegidos requieren `Authorization: Bearer <token>` de Sanctum. Consultar rutas con `php artisan route:list --path=api`.

## Seguridad / integraciones
- `PAYMENT_SANDBOX_FALLBACK=true` deja crear pagos y confirmarlos en el endpoint sandbox autenticado. No representa un cobro real.
- Mercado Pago requiere `MERCADOPAGO_ACCESS_TOKEN` y `MERCADOPAGO_WEBHOOK_SECRET`. Configurar la URL pública de webhook en el panel del proveedor. El webhook rechaza peticiones si falta el secreto o el access token; verifica HMAC y consulta el pago al proveedor antes de actualizar el estado.
- Google Identity requiere `GOOGLE_CLIENT_ID` igual al `aud` del ID token. El frontend manda la credencial al backend y el backend verifica el token contra Google. También queda el flujo Socialite redirect/callback.
- Google Pay usa entorno `TEST` y fallback de sandbox. Para cobros de producción hace falta un gateway/procesador compatible, merchant ID, dominio validado y verificación criptográfica del token; la aceptación en sandbox no debe usarse para cobrar.
- Sanctum emite tokens personales; HTTPS y rotación de secretos son obligatorios en producción.

## Alcance
Incluye autenticación correo/Google, onboarding, roles, datos de dominio, reservas con control de lugar y lista de espera, acceso/aforo, alertas pre-entreno, rutinas, nutrición, wearables de prueba persistidos, CRM anti-churn, inventario/POS, pagos sandbox y paneles por rol. La sincronización real de proveedores wearable y la autorización/captura productiva de pagos requieren las credenciales y contratos de cada proveedor. Ejecutar las pruebas del entorno antes de exponerlo a usuarios reales.
