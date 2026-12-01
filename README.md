# GymCore — plataforma de gestión de gimnasio

GymCore se entrega como monorepo con una API Laravel 13 y una SPA React 19 + TypeScript + Vite + Tailwind CSS v4.

[Documentación del proyecto con capturas del piloto](./GymCore%20-%20Documentaci%C3%B3n%20del%20proyecto%20actualizada.docx)

## Estado verificado en esta versión

- En la instalación limpia del piloto se ejecutaron las migraciones y se cargaron los datos de demostración. Vite compiló el frontend y se validó la sintaxis de los archivos PHP.
- PHPUnit cubre salud de la API, autenticación requerida, altas y membresías, acceso, reservas y lista de espera, permisos de coach, rutinas y pagos sandbox.
- En Chrome se completó el recorrido de recepción, coach y socio sobre el frontend compilado, incluidos el inicio y cierre de sesión bajo el mismo origen.

## Estructura
```text
gymcore/
├── backend/
│   ├── app/Console/Commands/AntiChurnCommand.php
│   ├── app/Http/Controllers/Api/
│   ├── app/Http/Middleware/EnsureRole.php
│   ├── app/Models/
│   ├── app/Notifications/
│   ├── app/Services/PaymentService.php
│   ├── bootstrap/app.php
│   ├── config/{auth,cors,database,sanctum,services,...}.php
│   ├── database/migrations/
│   ├── database/seeders/DatabaseSeeder.php
│   └── routes/{api,web,console}.php
└── frontend/
    ├── src/api/              # cliente HTTP
    ├── src/store/            # sesión Zustand
    ├── src/components/       # mapa corporal, modal, KPI
    ├── src/pages/            # login y onboarding
    ├── src/App.tsx           # módulos por rol
    └── src/styles.css        # tema oscuro y responsive
```

## Documentación y demostración de la entrega

Consulta [GymCore - Documentación del proyecto.docx](<GymCore - Documentación del proyecto.docx>) para ver la problemática, la solución, el modelo de datos y la matriz de requerimientos.

- **Registro:** abre **Crear cuenta**. Sanctum limita los tokens a 24 horas y permite configurar una vigencia menor mediante `SANCTUM_EXPIRATION`.
- **Administración:** en **Catálogos** puedes crear, consultar, editar, archivar y restaurar productos, planes y máquinas. En **Usuarios** puedes desactivar cuentas y congelar o reanudar membresías. La baja lógica conserva el historial de operaciones.
- **Entrenamiento:** el coach puede editar rutinas registradas. En el inicio del socio, **Reportar dolor** abre directamente la selección de zonas.
- **Migraciones:** para una instalación existente, ejecuta `php artisan migrate` desde `backend`. El script del piloto aplica las migraciones en cada arranque.

## Requisitos
- PHP 8.3+ con PDO y el driver elegido (pdo_mysql, pdo_pgsql o pdo_sqlite), Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, Session, Tokenizer y XML. BCMath es recomendable para importes.
- Composer 2.7+.
- MySQL 8+ o PostgreSQL 15+.
- Node.js 22.12+ o 20.19+ y npm.

## Arranque local
1. Para una instalación nueva, crea la base `gymcore` (MySQL/PostgreSQL), copia los archivos de ejemplo solo si faltan los `.env` y ajusta los valores `DB_*`. Ejecuta `php artisan key:generate` en `backend` solo si `APP_KEY` está vacía.
2. Instala y arranca la API. Usa --seed solo en una base nueva:
```bash
cd backend
composer install
php artisan migrate --seed
php artisan route:list --path=api
php artisan serve --host=127.0.0.1 --port=8000
```
3. Instalar y arrancar SPA en otra terminal:
```bash
cd frontend
npm install
npm run typecheck
npm run build
npm run dev
```
4. Abrir `http://localhost:5173`.


## Versión preliminar para el piloto interno

Desde la carpeta que contiene `backend` y `frontend`, ejecuta en PowerShell:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\start-pilot.ps1
```

Abre `http://127.0.0.1:4173`. En el primer arranque el script crea y siembra una base SQLite en `.pilot`, compila el frontend y sirve la aplicación y la API bajo el mismo origen. Los siguientes arranques conservan los datos y la clave de ese piloto. El script requiere PHP con PDO SQLite, Composer y las dependencias de ambos proyectos instaladas mediante `composer install` y `npm ci`, respectivamente. Puedes indicar otros puertos con `-Port` y `-ApiPort` o elegir otra base aislada con `-DataDirectory`.

Usa las cuentas de prueba indicadas abajo. Accede como administrador, abre **Usuarios → Nuevo socio**, selecciona un plan y luego abre **Acceso QR** para registrar la entrada y la salida por correo. Recepción registra la activación del plan sin generar un cobro y una renovación comienza al día siguiente de que termine el último periodo registrado. Los cobros de demostración se procesan en sandbox. Este arranque escucha solo en el equipo local y usa datos ficticios.

Para ejecutar las pruebas automatizadas del piloto desde `backend`:

```powershell
php -d extension=pdo_sqlite vendor/bin/phpunit --do-not-cache-result
```

Si PDO SQLite ya figura en `php -m`, omite `-d extension=pdo_sqlite`.

## Cuentas de prueba (Seeder)
| Perfil | Correo | Contraseña |
|---|---|---|
| Admin | `admin@gymcore.local` | `Admin123!` |
| Coach Laura | `laura@gymcore.local` | `Coach123!` |
| Coach Carlos | `carlos@gymcore.local` | `Coach123!` |
| Coach Sofía | `sofia@gymcore.local` | `Coach123!` |
| Cliente 1–10 | `cliente1@gymcore.local` … `cliente10@gymcore.local` | `Cliente123!` |

## Modo de pruebas
`frontend/.env`: `VITE_DEMO_AUTH_ENABLED=true`.
`backend/.env`: `PAYMENT_SANDBOX_FALLBACK=true`.
El modo local no crea usuarios falsos en el frontend: autentica contra los usuarios reales del Seeder y los endpoints del backend. Los cobros sandbox son registros de prueba, no cargos bancarios reales.

## Correo de confirmación de sesiones

Al confirmarse el pago de una sesión individual, el coach recibe una notificación en GymCore y el socio recibe un correo con el horario y la duración. El piloto usa el transporte de correo `log` y una cola síncrona. El mensaje de prueba queda en `backend/storage/logs/laravel.log`.

Para enviar correos a direcciones reales, configura `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` y `MAIL_FROM_ADDRESS` en el `.env` del backend, con los datos de tu proveedor. Configura `MAIL_SCHEME=smtps` para SMTP implícito por TLS, o la configuración que te indique el proveedor. Si el entorno usa `QUEUE_CONNECTION=database`, ejecuta `php artisan queue:work` desde `backend` para entregar los mensajes en cola.

## Variables externas
- Google: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, y `VITE_GOOGLE_CLIENT_ID` (mismo client ID web).
- Mercado Pago: `MERCADOPAGO_ACCESS_TOKEN`, `MERCADOPAGO_WEBHOOK_SECRET`, `VITE_MERCADOPAGO_PUBLIC_KEY`; configurar la URL `/api/webhooks/mercadopago` en el panel de MP.
- Google Pay: `GOOGLE_PAY_MERCHANT_ID`, `GOOGLE_PAY_ENVIRONMENT=TEST|PRODUCTION` y, para producción, un gateway/procesador que verifique el token criptográficamente.
- Aforo/comisiones: `GYM_CAPACITY`, `GYM_COMMISSION_PERCENT`.

## Verificación local

Ejecuta la suite de PHP indicada en la sección del piloto. Desde `frontend`, puedes comprobar TypeScript con `npm run typecheck` y crear una compilación con `npm run build`.


## Planes alimenticios y dispositivos

- **Coach:** abre **Nutrición → Nuevo plan**, selecciona al alumno y escribe las metas del día, comidas, horarios y notas. El alumno lo consulta en **Rutina → Plan alimenticio**.
- **Google Fit:** en **Actividad**, importa el ZIP de Takeout o un CSV de métricas diarias. Para sincronizar pasos de una cuenta compatible en la nube está la conexión de Google Health.
- **Garmin Connect:** importa el CSV de **Actividades → Todas las actividades → Exportar CSV** en Garmin Connect web.
- **Apple Watch:** en el iPhone, abre **Salud**, toca tu perfil y elige **Exportar todos los datos de salud**. GymCore lee los registros compatibles del reloj del ZIP o de `export.xml`.

La importación guarda resúmenes diarios de los últimos 365 días. Un archivo nuevo para la misma fuente y fecha actualiza ese día. Puedes quitar los datos desde cada tarjeta. Los ZIP requieren la extensión PHP `zip`; Apple Health requiere además `xmlreader`. El piloto admite archivos de hasta 50 MB. En otro servidor configura PHP con upload_max_filesize=50M y post_max_size=52M, y permite al menos 52 MB de solicitud en el proxy para admitir el formulario multipart.

### Activar la conexión de Google Health

1. Habilita Google Health API en Google Cloud y crea un cliente OAuth de aplicación web con el alcance de lectura de actividad `https://www.googleapis.com/auth/googlehealth.activity_and_fitness.readonly`.
2. Registra `http://127.0.0.1:4173/wearables/google-health/callback` para el piloto local o `https://<dominio>/wearables/google-health/callback` para la instalación correspondiente. La ruta debe servir el frontend React.
3. Configura `GOOGLE_HEALTH_CLIENT_ID`, `GOOGLE_HEALTH_CLIENT_SECRET` y `GOOGLE_HEALTH_REDIRECT_URI` en el `.env` del backend. Reinicia la aplicación con esa configuración. Para una app de prueba en Google Cloud, agrega las cuentas autorizadas a la lista de usuarios de prueba.
4. En **Actividad**, el socio concede acceso desde su cuenta vinculada a Google Health y luego pulsa **Sincronizar pasos**. Se consultan los últimos 30 días.

Consulta la [configuración de Google Health API](https://developers.google.com/health/setup), las [exportaciones de Garmin Connect](https://support.garmin.com/in-ID/?faq=W1TvTPW8JZ6LfJSfK512Q8) y la [exportación de la app Salud](https://support.apple.com/en-me/guide/iphone/iph5ede58c3d/ios).

## Límites conocidos antes de producción
Este repositorio deja una base ejecutable por módulos, pero **no debe desplegarse como sistema de gimnasio en producción sin completar y probar los elementos siguientes**:

- **Pagos:** Mercado Pago crea preferencias y verifica los webhooks cuando están configurados los secretos; en sandbox registra transacciones de prueba. La renovación automática usa suscripciones de Mercado Pago. Google Pay se mantiene en TEST.
- **Google OAuth:** el frontend usa Google Identity Services y el backend verifica el ID token contra el `client_id`. Configura el mismo ID web en ambos lados. También existe la ruta Socialite para el flujo de redirección.
- **Acceso QR:** la API emite tokens firmados de 120 segundos y de un solo uso para socios con un periodo vigente pagado. El panel deja la operación de recepción lista para validación manual; no está integrada la cámara/lector QR del navegador.
- **Dispositivos:** la sincronización de Google Health requiere configurar OAuth. La sincronización continua de Garmin requiere acceso empresarial a Garmin Connect, y la del Apple Watch requiere una app iOS con HealthKit. El sitio ofrece importación de sus archivos.
- **Interfaces y reservas:** están conectados los flujos base de cliente, coach y administración descritos en la API; la lista de espera promueve al siguiente usuario y genera una notificación al liberarse un lugar. No equivale a un CRUD administrativo exhaustivo para cada campo, editor de perfil de coach completo, vista master-detail pulida de tablet, asignación masiva de rutinas, penalización configurable por cancelación tardía ni exportación PDF de recibos.
- **POS:** la ruta administrativa registra ventas y descuenta stock; los pagos de mostrador están conectados a efectivo. No se debe asumir que el POS ya ofrece checkout de tarjeta/Google Pay.
- **Escala y operación:** hay pruebas de carga, volumen y disponibilidad reproducibles. La validación en producción debe usar su propia infraestructura y horarios. Conserva los respaldos, las políticas de retención, HTTPS, las colas y la revisión de seguridad como parte de la puesta en operación.

## Cobros y acceso digital

En **Socio → Tienda → Renovación automática**, el socio elige un plan, revisa el importe y la frecuencia en días y autoriza el cobro en Mercado Pago. Puede cancelar la autorización desde la misma sección. El periodo ya pagado conserva su fecha de vencimiento. Cada factura aprobada registra un solo pago y agrega un solo periodo de membresía.

Para validar la integración con el proveedor, configura `MERCADOPAGO_ACCESS_TOKEN` y `MERCADOPAGO_WEBHOOK_SECRET` del mismo entorno, `APP_URL` y `FRONTEND_URL` con las URL correspondientes, y `PAYMENT_SANDBOX_FALLBACK=false` en producción. Registra la URL pública por HTTPS `/api/webhooks/mercadopago` en **Tus integraciones** y selecciona `payment`, `subscription_preapproval` y `subscription_authorized_payment`. Con las credenciales de prueba del proveedor, comprueba el primer cobro, una renovación y la cancelación antes de habilitar cobros en vivo. [Webhooks de Mercado Pago](https://www.mercadopago.com.mx/developers/es/docs/subscriptions/additional-content/your-integrations/notifications/webhooks)

El alta permite iniciar sesión y consultar los planes. La sección de acceso solo muestra un QR cuando hay un pago confirmado asociado a la membresía vigente. La asignación de un plan desde recepción permite registrar accesos por correo y mantiene el QR bloqueado hasta que haya un periodo vigente pagado. Los pagos anteriores se vinculan automáticamente cuando existe una sola coincidencia de socio, plan y fecha exacta de creación y pago.

## Carga y disponibilidad

Desde la raíz, levanta una instancia aislada con 200 socios, una rutina por socio, 10,000 entradas y 10,000 entrenamientos. PHP requiere PDO SQLite y OPcache para el modo con varios procesos. Estos comandos usan una carpeta nueva para cada corrida.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/start-performance.ps1 -Port 8583 -Workers 12 -Directory .pilot/carga-01
```

Ejecuta el comando de medición en otra terminal.

```powershell
node scripts/measure-performance.mjs http://127.0.0.1:8583 .pilot/carga-01/fixture.json
```

Se lanzan 200 solicitudes autenticadas por consulta, registrando mediana, percentil 95, máximo y errores. La salida verifica el máximo de 1.5 segundos para aforo y rutina y el máximo de 2 segundos para las consultas de la muestra con volumen. La corrida local con Windows, SQLite, 12 procesos PHP y OPcache obtuvo un máximo de 3.007 s en aforo y 3.152 s en rutinas, ambas con 200 respuestas exitosas. Con el mismo volumen, el máximo de las consultas individuales fue de 51 ms y el registro concurrente de 10 entrenamientos llegó a 382 ms. La validación con la infraestructura de entrega queda pendiente.

`/api/health/ready` devuelve 200 cuando la API y la base de datos responden, y 503 cuando no hay conexión con la base. Ejecuta el monitor desde un equipo independiente durante el horario real de servicio. El horario predeterminado cubre todo el día. Puedes ajustar `GYM_TIME_ZONE`, `GYM_OPENS`, `GYM_CLOSES` y `GYM_OPEN_DAYS`, con días como `Mon,Tue,Wed,Thu,Fri`.

```powershell
node scripts/monitor-availability.mjs https://api.example.com/api/health/ready .pilot/disponibilidad.jsonl 60
node scripts/monitor-availability.mjs report .pilot/disponibilidad.jsonl 60
```

El informe muestra el porcentaje de respuestas exitosas y qué parte de las muestras esperadas se recopiló. La prueba local obtuvo 13 respuestas exitosas en 60 segundos. La meta de 99.5 % se evalúa con el mes completo.

## Medir la cobertura del backend

Ejecuta el comando desde `backend` con Xdebug activo para el PHP de la terminal. [Descargas de Xdebug](https://xdebug.org/download)

```powershell
php -d xdebug.mode=coverage -d extension=pdo_sqlite vendor/bin/phpunit --do-not-cache-result --coverage-text=../.pilot/coverage-backend.txt
```
