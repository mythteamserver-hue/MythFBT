$ErrorActionPreference = 'Stop'

$workbench = $PSScriptRoot
$php = (Get-Command php -CommandType Application).Source
$port = 8014
$url = "http://127.0.0.1:$port/forum"

if (Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue) {
    throw "TCP $port 已有服務監聽，請確認執行中的服務後再啟動。"
}

$storage = Join-Path $workbench 'storage'
foreach ($directory in @('framework/views', 'framework/sessions', 'framework/cache/data', 'logs')) {
    New-Item -ItemType Directory -Path (Join-Path $storage $directory) -Force | Out-Null
}

$environment = Join-Path $workbench '.env'
if (-not (Test-Path -LiteralPath $environment)) {
    $key = [Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
    Set-Content -LiteralPath $environment -Value @('APP_ENV=local', "APP_KEY=base64:$key", "APP_URL=http://127.0.0.1:$port")
}

$database = Join-Path $workbench 'database/forum.sqlite'
if (-not (Test-Path -LiteralPath $database)) {
    New-Item -ItemType File -Path $database | Out-Null
}

$artisan = Join-Path $workbench 'artisan'
& $php $artisan migrate --force --no-interaction
if ($LASTEXITCODE -ne 0) { throw '論壇測試站資料庫遷移失敗。' }
& $php $artisan db:seed '--class=B2BMarket\ForumCore\Workbench\ForumDemoSeeder' --force --no-interaction
if ($LASTEXITCODE -ne 0) { throw '論壇測試站示範資料初始化失敗。' }

$public = Join-Path $workbench 'public'
$server = Start-Process -FilePath $php -ArgumentList "-S 127.0.0.1:${port} -t `"$public`"" -WorkingDirectory $workbench -WindowStyle Hidden -RedirectStandardOutput (Join-Path $storage 'logs/server.out.log') -RedirectStandardError (Join-Path $storage 'logs/server.err.log') -PassThru
try {
    $response = Invoke-WebRequest -Uri $url -TimeoutSec 10
    if ($response.StatusCode -ne 200) { throw "論壇測試站回傳 HTTP $($response.StatusCode)。" }
} catch {
    if (-not $server.HasExited) { Stop-Process -InputObject $server }
    throw
}

Write-Output "論壇測試站已啟動，PID $($server.Id)。$url"
