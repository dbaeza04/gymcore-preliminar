param(
    [ValidateRange(1024, 65535)][int]$Port = 8383,
    [ValidateRange(1, 16)][int]$Workers = 1,
    [string]$Directory = (Join-Path $PSScriptRoot '../.pilot/performance')
)

$ErrorActionPreference = 'Stop'
$directoryPath = (New-Item -ItemType Directory -Path $Directory -Force).FullName
$phpOptions = @()
if ((& php -m) -notcontains 'pdo_sqlite') { $phpOptions = @('-d', 'extension=pdo_sqlite') }

$random = [Security.Cryptography.RandomNumberGenerator]::Create()
try {
    $bytes = New-Object byte[] 32
    $random.GetBytes($bytes)
    $env:APP_KEY = 'base64:' + [Convert]::ToBase64String($bytes)
} finally { $random.Dispose() }

$env:APP_ENV = 'pilot'
$env:APP_DEBUG = 'false'
Push-Location (Join-Path $PSScriptRoot '../backend')
try { $cacheDirectory = (Resolve-Path -LiteralPath $directoryPath -Relative).Replace('\', '/') }
finally { Pop-Location }
$env:APP_CONFIG_CACHE = "$cacheDirectory/config.php"
$env:APP_ROUTES_CACHE = "$cacheDirectory/routes.php"
$env:DB_CONNECTION = 'sqlite'
$env:DB_URL = 'null'
$env:DB_DATABASE = Join-Path $directoryPath 'performance.sqlite'
$env:LOG_CHANNEL = 'stderr'
$env:CACHE_STORE = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:MAIL_MAILER = 'array'
$env:MERCADOPAGO_ACCESS_TOKEN = 'null'
$env:MERCADOPAGO_WEBHOOK_SECRET = 'null'
$env:PAYMENT_SANDBOX_FALLBACK = 'false'

& php @phpOptions (Join-Path $PSScriptRoot 'seed-performance.php') $directoryPath
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

Push-Location (Join-Path $PSScriptRoot '../backend/public')
try {
    if ($Workers -eq 1) {
        & php @phpOptions -S "127.0.0.1:$Port" '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
    } else {
        & php @phpOptions ../artisan config:cache
        if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
        & php @phpOptions ../artisan route:cache
        if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
        & node (Join-Path $PSScriptRoot 'serve-performance.mjs') $Port $Workers (Join-Path $directoryPath 'opcache')
    }
} finally { Pop-Location }
