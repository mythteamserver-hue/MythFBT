[CmdletBinding()]
param(
    [ValidatePattern('^\d+\.\d+\.\d+$')][string]$Version = '0.9.1',
    [string]$WixDirectory
)
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot
$dist = Join-Path $root 'dist'
New-Item -ItemType Directory -Force $dist | Out-Null
$stage = Join-Path $dist ('stage-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $stage | Out-Null

Push-Location $root
try {
    & npm --prefix (Join-Path $root 'src') run build:forum-editor
    if ($LASTEXITCODE -ne 0) { throw '論壇編輯器建置失敗。' }
    $editorBuild = Join-Path $root 'src/packages/forum-core/resources/editor/build'
    $editorVendor = Join-Path $root 'src/vendor/b2bmarket/forum-core/resources/editor/build'
    New-Item -ItemType Directory -Force $editorVendor | Out-Null
    foreach ($asset in @('editor.js', 'editor.css', 'LICENSES.txt')) {
        Copy-Item -LiteralPath (Join-Path $editorBuild $asset) -Destination (Join-Path $editorVendor $asset)
    }
    $paths = git ls-files --cached --others --exclude-standard -- src docker
    if ($LASTEXITCODE -ne 0) { throw '無法列出發行來源。' }
    foreach ($path in $paths | Sort-Object -Unique) {
        if ($path -match '^src/(tests/|\.env|packages/forum-core/workbench/|bootstrap/cache/|storage/|AGENTS\.md|CLAUDE\.md|boost\.json)') { continue }
        $target = Join-Path $stage $path
        New-Item -ItemType Directory -Force (Split-Path $target) | Out-Null
        Copy-Item -LiteralPath (Join-Path $root $path) -Destination $target
    }
    foreach ($dir in @('src/bootstrap/cache','src/storage/framework/views','src/storage/framework/sessions','src/storage/logs')) {
        New-Item -ItemType Directory -Force (Join-Path $stage $dir) | Out-Null
        New-Item -ItemType File (Join-Path $stage "$dir/.gitkeep") | Out-Null
    }
    $buildCommit = git rev-parse HEAD
    if ($LASTEXITCODE -ne 0) { throw '無法取得來源 Commit。' }
    $buildDirty = [bool](git status --porcelain -- src docker release)
    $buildInfo = [ordered]@{
        version = $Version
        commit = $buildCommit.Trim()
        built_at = [DateTimeOffset]::UtcNow.ToString('o')
        dirty = $buildDirty
        plugin_api = '0.1.0'
    }
    $buildInfo | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $stage 'src/resources/forum-build.json') -Encoding utf8NoBOM
    Copy-Item (Join-Path $PSScriptRoot 'payload/*') $stage
    Copy-Item (Join-Path $PSScriptRoot '安裝說明.md') $stage
    Copy-Item -LiteralPath (Join-Path $root 'LICENSE') -Destination (Join-Path $stage 'LICENSE')
    Set-Content -LiteralPath (Join-Path $stage '.dockerignore') -Value "*`n!docker/`n!docker/php/`n!docker/php/Dockerfile"
    & robocopy (Join-Path $root 'src/vendor') (Join-Path $stage 'src/vendor') /E /XJ /XD workbench .git /XF .env .env.* auth.json *.sqlite *.sqlite-* *.log /NFL /NDL /NJS /NJH /NP
    if ($LASTEXITCODE -ge 8) { throw '複製 Composer 依賴失敗。' }
    & composer "--working-dir=$stage/src" install --no-dev --no-interaction --no-scripts
    if ($LASTEXITCODE -ne 0) { throw '正式依賴安裝失敗。' }
    if (Test-Path -LiteralPath (Join-Path $stage 'src/vendor/b2bmarket/forum-core/workbench')) {
        throw '正式封裝包含論壇測試站，請檢查 Composer 套件內容。'
    }
    $zip = Join-Path $dist "B2BMarket-Forum-$Version.zip"
    if (Test-Path -LiteralPath $zip) { Remove-Item -LiteralPath $zip }
    [IO.Compression.ZipFile]::CreateFromDirectory($stage, $zip)

    if ($WixDirectory) {
        $source = Join-Path $PSScriptRoot 'windows'
        $obj = Join-Path $dist 'Forum.wixobj'
        $msi = Join-Path $dist "B2BMarket-Forum-$Version-x64-zh-TW.msi"
        & (Join-Path $WixDirectory 'candle.exe') -nologo -arch x64 "-dVersion=$Version" "-dZip=$zip" "-dSource=$source" "-dLicense=$source/InstallInfo.rtf" -out $obj (Join-Path $source 'Forum.wxs')
        if ($LASTEXITCODE -ne 0) { throw 'WiX 編譯失敗。' }
        & (Join-Path $WixDirectory 'light.exe') -nologo -ext WixUIExtension -cultures:zh-tw -out $msi $obj
        if ($LASTEXITCODE -ne 0) { throw 'MSI 建置失敗。' }
        Get-FileHash -LiteralPath $msi
    }
    Get-FileHash -LiteralPath $zip
    Write-Host "驗收來源 $stage"
} finally {
    Pop-Location
}
