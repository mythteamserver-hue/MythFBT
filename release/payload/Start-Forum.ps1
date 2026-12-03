[CmdletBinding()]
param(
    [ValidateRange(1024,65535)][int]$Port = 8015,
    [string]$DataDirectory = (Join-Path $env:LOCALAPPDATA 'B2BMarketForum'),
    [switch]$CommandLine,
    [switch]$NoBrowser
)
$ErrorActionPreference = 'Stop'

function Invoke-ForumDocker {
    & docker @args
    if ($LASTEXITCODE -ne 0) { throw 'Docker Compose 操作失敗，請檢查上方訊息。' }
}

function New-ForumSecret {
    [Convert]::ToHexString([Security.Cryptography.RandomNumberGenerator]::GetBytes(32)).ToLowerInvariant()
}

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) { throw '請先安裝 Docker 與 Docker Compose。' }
Invoke-ForumDocker compose version
if ((Invoke-ForumDocker info --format '{{.OSType}}') -ne 'linux') { throw '請啟動 Docker 的 Linux 容器引擎。' }

New-Item -ItemType Directory -Path $DataDirectory -Force | Out-Null
$envFile = Join-Path $DataDirectory 'forum.env'
$compose = @('compose', '--env-file', $envFile, '-f', (Join-Path $PSScriptRoot 'compose.yaml'))
if (-not (Test-Path -LiteralPath $envFile)) {
    $listener = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback, $Port)
    try { $listener.Start() } catch { throw "本機連接埠 $Port 已使用，請用 -Port 指定另一個連接埠。" }
    finally { $listener.Stop() }
    $appKey = [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
    $content = @(
        'COMPOSE_PROFILES=local', "FORUM_PORT=$Port", "FORUM_URL=http://127.0.0.1:$Port",
        "FORUM_APP_KEY=base64:$appKey", "FORUM_INSTALL_TOKEN=$(New-ForumSecret)",
        "FORUM_DB_PASSWORD=$(New-ForumSecret)", "FORUM_REDIS_PASSWORD=$(New-ForumSecret)"
    )
    $stream = [IO.File]::Open($envFile, [IO.FileMode]::CreateNew)
    try {
        $writer = [IO.StreamWriter]::new($stream)
        try { $writer.WriteLine(($content -join [Environment]::NewLine)) } finally { $writer.Dispose() }
    } finally { $stream.Dispose() }
}

Write-Host '正在啟動論壇服務。'
Invoke-ForumDocker @compose up -d --wait
$ready = $false
for ($attempt = 0; $attempt -lt 12; $attempt++) {
    & docker @compose exec -T app php artisan migrate --isolated --force --no-interaction --quiet
    if ($LASTEXITCODE -eq 0) { $ready = $true; break }
    Start-Sleep -Seconds 2
}
if (-not $ready) { throw '資料庫或快取尚未就緒。修正連線後可重跑本指令。' }

foreach ($command in @('config:clear', 'route:clear', 'view:clear')) {
    Invoke-ForumDocker @compose exec -T app php artisan $command --no-interaction --quiet
}

$settings = Get-Content -LiteralPath $envFile | ConvertFrom-StringData
$base = "http://127.0.0.1:$($settings.FORUM_PORT)"
$reply = Invoke-WebRequest "$base/install" -SkipHttpErrorCheck -TimeoutSec 15
switch ($reply.StatusCode) {
    200 {
        Write-Host "安裝代碼 $($settings.FORUM_INSTALL_TOKEN)"
        if ($CommandLine) { Invoke-ForumDocker @compose exec app php artisan forum:install }
        elseif (-not $NoBrowser) { Start-Process "$base/install" }
        Write-Host "$base/install"
    }
    404 {
        Write-Host "論壇 $base/forum"
        if (-not $NoBrowser) { Start-Process "$base/forum" }
    }
    default { throw "安裝頁回傳 HTTP $($reply.StatusCode)。" }
}
