$ErrorActionPreference = 'Stop'
$package = Join-Path $PSScriptRoot 'B2BMarket-Forum.zip'
$hash = (Get-FileHash -LiteralPath $package -Algorithm SHA256).Hash
$payload = Join-Path $env:LOCALAPPDATA "B2BMarketForum/releases/$hash"
$marker = Join-Path $payload '.extracted'
if (-not (Test-Path -LiteralPath $marker)) {
    Expand-Archive -LiteralPath $package -DestinationPath $payload -Force
    New-Item -ItemType File -Path $marker -Force | Out-Null
}
& (Join-Path $payload 'Start-Forum.ps1')
