param(
    [ValidateRange(1024, 65535)][int]$Port = 4173,
    [ValidateRange(1024, 65535)][int]$ApiPort = 8180,
    [string]$DataDirectory = (Join-Path $PSScriptRoot '.pilot')
)

$ErrorActionPreference = 'Stop'
if ($Port -eq $ApiPort) { throw 'Usa puertos distintos para la aplicación y la API.' }

$backend = Join-Path $PSScriptRoot 'backend'
$frontend = Join-Path $PSScriptRoot 'frontend'
if (!(Test-Path -LiteralPath (Join-Path $backend 'vendor/autoload.php'))) {
    throw 'Instala las dependencias con composer install desde backend.'
}
if (!(Test-Path -LiteralPath (Join-Path $frontend 'node_modules/vite/bin/vite.js'))) {
    throw 'Instala las dependencias con npm ci desde frontend.'
}

$php = (Get-Command php -CommandType Application | Select-Object -First 1).Source
$phpOptions = @()
if ((& $php -m) -notcontains 'pdo_sqlite') { $phpOptions = @('-d', 'extension=pdo_sqlite') }
if ((& $php @phpOptions -m) -notcontains 'pdo_sqlite') { throw 'Habilita PDO SQLite en PHP.' }

$pilot = (New-Item -ItemType Directory -Path $DataDirectory -Force).FullName
$url = "http://127.0.0.1:$Port"
$db = Join-Path $pilot 'pilot.sqlite'
$key = Join-Path $pilot 'app-key'
$dist = Join-Path $pilot 'dist'
$firstRun = !(Test-Path -LiteralPath $db)
if (!(Test-Path -LiteralPath $key)) {
    if (!$firstRun) { throw 'Falta la clave de la base existente del piloto. Recupera el archivo app-key.' }
    $random = [Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $bytes = New-Object byte[] 32
        $random.GetBytes($bytes)
        [IO.File]::WriteAllText($key, 'base64:' + [Convert]::ToBase64String($bytes))
    } finally {
        $random.Dispose()
    }
}

$env:APP_ENV = 'pilot'
$env:APP_NAME = 'GymCore Pilot'
$env:APP_KEY = [IO.File]::ReadAllText($key)
$env:APP_DEBUG = 'false'
$env:APP_URL = $url
$env:FRONTEND_URL = $url
$env:APP_CONFIG_CACHE = Join-Path $pilot 'config.php'
$env:APP_ROUTES_CACHE = Join-Path $pilot 'routes.php'
$env:DB_CONNECTION = 'sqlite'
$env:DB_URL = 'null'
$env:DB_FOREIGN_KEYS = 'true'
$env:DB_DATABASE = $db
$env:SESSION_DRIVER = 'database'
$env:SESSION_CONNECTION = 'sqlite'
$env:SESSION_COOKIE = "gymcore-pilot-$Port"
$env:SESSION_DOMAIN = 'null'
$env:SESSION_SECURE_COOKIE = 'false'
$env:SANCTUM_STATEFUL_DOMAINS = "127.0.0.1:$Port"
$env:CORS_ALLOWED_ORIGINS = $url
$env:CACHE_STORE = 'database'
$env:QUEUE_CONNECTION = 'sync'
$env:MAIL_MAILER = 'log'
$env:LOG_CHANNEL = 'stderr'
$env:BCRYPT_ROUNDS = '12'
$env:COACH_INVITATION_CODE = 'null'
$env:GOOGLE_CLIENT_ID = 'null'
$env:GOOGLE_CLIENT_SECRET = 'null'
$env:MERCADOPAGO_ACCESS_TOKEN = 'null'
$env:MERCADOPAGO_WEBHOOK_SECRET = 'null'
$env:GOOGLE_PAY_ENVIRONMENT = 'TEST'
$env:PAYMENT_SANDBOX_FALLBACK = 'true'
$env:VITE_API_URL = '/api'
$env:VITE_DEMO_AUTH_ENABLED = 'true'
$env:VITE_PAYMENT_SANDBOX_FALLBACK = 'true'
$env:VITE_GOOGLE_PAY_ENVIRONMENT = 'TEST'
$env:VITE_GOOGLE_CLIENT_ID = $null
$env:VITE_MERCADOPAGO_PUBLIC_KEY = $null
$env:GYMCORE_API_PROXY_TARGET = "http://127.0.0.1:$ApiPort"

Push-Location $backend
try {
    if ($firstRun) {
        $env:DB_DATABASE = Join-Path $pilot ("install-" + [guid]::NewGuid() + '.sqlite')
        try {
            New-Item -ItemType File -Path $env:DB_DATABASE | Out-Null
            & $php @phpOptions artisan migrate --seed --force
            if ($LASTEXITCODE -ne 0) { throw 'Falló la instalación de la base del piloto.' }
            Move-Item -LiteralPath $env:DB_DATABASE -Destination $db
        } finally {
            if (Test-Path -LiteralPath $env:DB_DATABASE) { Remove-Item -LiteralPath $env:DB_DATABASE }
            $env:DB_DATABASE = $db
        }
    } else {
        & $php @phpOptions artisan migrate --force
        if ($LASTEXITCODE -ne 0) { throw 'Fallaron las migraciones del piloto.' }
    }
} finally { Pop-Location }

Push-Location $frontend
$api = $null
try {
    & npm.cmd run build -- --mode pilot --outDir $dist --no-emptyOutDir
    if ($LASTEXITCODE -ne 0) { throw 'Falló la compilación del piloto.' }

    $api = Start-Process -FilePath $php -WindowStyle Hidden -PassThru -WorkingDirectory (Join-Path $backend 'public') -ArgumentList (
        $phpOptions + @('-d', 'upload_max_filesize=50M', '-d', 'post_max_size=52M', '-S', "127.0.0.1:$ApiPort", '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')
    )
    $health = $null
    for ($attempt = 0; $attempt -lt 20; $attempt++) {
        if ($api.HasExited) { throw "Laravel no pudo escuchar en el puerto $ApiPort." }
        try {
            $health = Invoke-RestMethod "$env:GYMCORE_API_PROXY_TARGET/api/health" -TimeoutSec 2
            if ($health.status -eq 'ok') { break }
        } catch { Start-Sleep -Milliseconds 250 }
    }
    if ($health.status -ne 'ok') { throw 'Laravel no respondió a la verificación de salud.' }

    Write-Host "GymCore preliminar en $url. Pulsa Ctrl+C para detenerlo."
    & node node_modules/vite/bin/vite.js preview --mode pilot --host 127.0.0.1 --port $Port --strictPort --outDir $dist
    if ($LASTEXITCODE -ne 0) { throw 'Se detuvo el servidor del frontend.' }
} finally {
    if ($api -and !$api.HasExited) { Stop-Process -Id $api.Id }
    Pop-Location
}
