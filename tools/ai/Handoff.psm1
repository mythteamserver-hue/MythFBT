Set-StrictMode -Version Latest
$script:WorkspaceRoot = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))

function Assert-HandoffPhysicalPath {
    param([Parameter(Mandatory)][string]$Path)
    $root = [IO.Path]::GetFullPath($script:WorkspaceRoot).TrimEnd('\','/')
    $full = [IO.Path]::GetFullPath($Path)
    if (!$full.StartsWith($root + [IO.Path]::DirectorySeparatorChar, [StringComparison]::OrdinalIgnoreCase)) {
        throw 'Path must be inside the forum workspace.'
    }
    $cursor = $full
    while ($cursor.Length -ge $root.Length) {
        if (Test-Path -LiteralPath $cursor) {
            $item = Get-Item -LiteralPath $cursor -Force
            if (($item.Attributes -band [IO.FileAttributes]::ReparsePoint) -ne 0) { throw 'Reparse points are not allowed.' }
        }
        if ($cursor -eq $root) { break }
        $cursor = [IO.Path]::GetDirectoryName($cursor)
    }
    return $full
}

function Test-HandoffSensitivePath {
    param([string]$RelativePath)
    return $RelativePath -match '(?i)(^|/)(\.env[^/]*|auth\.json|credentials[^/]*|secrets?[^/]*|id_rsa[^/]*|id_ed25519[^/]*)(/|$)|\.(pem|key|pfx|p12)$'
}

function Resolve-HandoffPath {
    param([Parameter(Mandatory)][string]$RelativePath)
    if ([string]::IsNullOrWhiteSpace($RelativePath) -or $RelativePath -match '[:*?"<>|~\x00-\x1f]' -or [IO.Path]::IsPathRooted($RelativePath)) {
        throw 'Expected a plain relative file path.'
    }
    $normal = $RelativePath.Replace('\','/')
    foreach ($part in $normal.Split('/')) {
        if ($part -in @('', '.', '..') -or $part -match '[. ]$|^(?i:con|prn|aux|nul|com[1-9]|lpt[1-9])(\.|$)') {
            throw 'Unsafe path component.'
        }
    }
    if ($normal -match '(^|/)(?i:\.git|\.codex|\.agents)(/|$)|(^|/)(?i:\.ai/handoff|tools/ai)(/|$)' -or (Test-HandoffSensitivePath $normal)) {
        throw 'Protected or sensitive file cannot be a task target.'
    }
    $full = Assert-HandoffPhysicalPath (Join-Path $script:WorkspaceRoot $normal)
    if (Test-Path -LiteralPath $full -PathType Container) { throw 'Targets must be files, not directories.' }
    return $full
}

function Read-HandoffTask {
    param([Parameter(Mandatory)][string]$Path)
    $full = Assert-HandoffPhysicalPath $Path
    $relative=[IO.Path]::GetRelativePath($script:WorkspaceRoot,$full).Replace('\','/')
    if ((Test-HandoffSensitivePath $relative) -or [IO.Path]::GetExtension($full) -ine '.json' -or (Get-Item -LiteralPath $full).Length -gt 1MB) {
        throw 'Task input must be a non-sensitive JSON file no larger than 1 MB.'
    }
    $task = Get-Content -LiteralPath $full -Raw | ConvertFrom-Json -AsHashtable -Depth 24
    if ($task -isnot [System.Collections.IDictionary]) { throw 'Task must be a JSON object.' }
    $keys = @('schema_version','task_id','title','objective','allowed_paths','operations','acceptance','verification','timeout_seconds')
    foreach ($key in $task.Keys) { if ($keys -cnotcontains $key) { throw "Unknown task field: $key" } }
    foreach ($key in $keys) { if (!$task.Contains($key)) { throw "Missing task field: $key" } }
    $id = [guid]::Empty
    if ($task.schema_version -isnot [long] -or $task.schema_version -ne 1 -or $task.task_id -isnot [string] -or ![guid]::TryParseExact($task.task_id,'D',[ref]$id)) {
        throw 'Invalid task schema or UUID.'
    }
    if ($full.Replace('\','/') -match '/\.ai/handoff/tasks/([^/]+)/task.json$' -and $Matches[1] -ne $id.ToString()) { throw 'Stored task ID does not match its directory.' }
    foreach ($key in @('title','objective')) {
        if ($task[$key] -isnot [string] -or [string]::IsNullOrWhiteSpace($task[$key]) -or $task[$key].Length -gt 4000) { throw "Invalid $key" }
    }
    if ($task.timeout_seconds -isnot [long] -or $task.timeout_seconds -lt 1 -or $task.timeout_seconds -gt 900) { throw 'Timeout must be an integer from 1 to 900.' }
    foreach ($key in @('allowed_paths','operations','acceptance','verification')) {
        if ($task[$key] -isnot [array] -or $task[$key].Count -eq 0 -or $task[$key].Count -gt 100) { throw "Invalid list: $key" }
    }
    $seen = [Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase)
    foreach ($path in $task.allowed_paths) {
        if ($path -isnot [string]) { throw 'Path must be a string.' }
        $resolved = Resolve-HandoffPath $path
        if (!$seen.Add($resolved)) { throw 'Duplicate task path.' }
    }
    foreach ($operation in $task.operations) { if ($operation -cnotin @('create','update')) { throw 'H1 supports create/update only.' } }
    foreach ($condition in $task.acceptance) { if ($condition -isnot [string] -or [string]::IsNullOrWhiteSpace($condition)) { throw 'Invalid acceptance condition.' } }
    foreach ($check in $task.verification) {
        if ($check -isnot [Collections.IDictionary] -or !$check.Contains('id') -or $check.id -cnotin @('git-diff-check','php-lint','phpunit-files')) { throw 'Unknown verification ID.' }
        $allowed = if ($check.id -eq 'git-diff-check') { @('id') } else { @('id','paths') }
        foreach ($key in $check.Keys) { if ($allowed -cnotcontains $key) { throw 'Unknown verification parameter.' } }
        if ($check.id -ne 'git-diff-check') {
            if (!$check.Contains('paths') -or $check.paths -isnot [array] -or !$check.paths.Count) { throw 'Verification requires explicit file paths.' }
            foreach ($path in $check.paths) {
                if ($path -isnot [string]) { throw 'Invalid verification path.' }
                $resolved = Resolve-HandoffPath $path
                if ($check.id -eq 'php-lint' -and !$seen.Contains($resolved)) { throw 'Lint path is outside task targets.' }
                if ($path -notmatch '(?i)\.php$') { throw 'Verification requires PHP files.' }
                if ($check.id -eq 'phpunit-files' -and $path.Replace('\','/') -notmatch '^src/tests/(Unit|Feature)/.+\.php$') { throw 'Test file is outside supported test directories.' }
            }
        }
    }
    return $task
}

function Get-HandoffTextHash {
    param([string]$Text)
    return [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData([Text.Encoding]::UTF8.GetBytes($Text))).ToLowerInvariant()
}

function Invoke-HandoffGit {
    param([string[]]$Arguments, [switch]$AllowUnborn, [switch]$AllowNoMatch)
    $info=[Diagnostics.ProcessStartInfo]::new('git')
    $info.UseShellExecute=$false
    $info.RedirectStandardOutput=$true; $info.RedirectStandardError=$true
    $info.StandardOutputEncoding=[Text.UTF8Encoding]::new($false)
    $info.ArgumentList.Add('-C'); $info.ArgumentList.Add($script:WorkspaceRoot)
    foreach ($arg in $Arguments) { $info.ArgumentList.Add($arg) }
    $process=[Diagnostics.Process]::Start($info)
    try {
        $output=$process.StandardOutput.ReadToEndAsync()
        $errors=$process.StandardError.ReadToEndAsync()
        $process.WaitForExit()
        if ($process.ExitCode -ne 0) {
            if ($AllowUnborn -and $process.ExitCode -eq 128) { return 'unborn' }
            if ($AllowNoMatch -and $process.ExitCode -eq 1) { return '' }
            throw "Git read failed: $($errors.GetAwaiter().GetResult())"
        }
        return $output.GetAwaiter().GetResult()
    } finally { $process.Dispose() }
}

function Get-HandoffSnapshot {
    $head=(Invoke-HandoffGit @('rev-parse','--verify','HEAD') -AllowUnborn).Trim()
    $index=Invoke-HandoffGit @('ls-files','--stage','-z')
    $tracked=[Collections.Generic.HashSet[string]]::new([StringComparer]::OrdinalIgnoreCase)
    foreach ($line in $index.Split([char]0)) {
        if ($line) { $null=$tracked.Add(($line -split "`t",2)[1]) }
    }
    $names=Invoke-HandoffGit @('ls-files','--cached','--others','--exclude-standard','-z')
    $entries=[ordered]@{}
    foreach ($name in @($names.Split([char]0) | Where-Object { $_ } | Sort-Object -Unique)) {
        $relative=$name.Replace('\','/')
        if ($relative -match '^(?i:\.ai/handoff)(/|$)' -or (Test-HandoffSensitivePath $relative)) { continue }
        $full=Assert-HandoffPhysicalPath (Join-Path $script:WorkspaceRoot $relative)
        $exists=Test-Path -LiteralPath $full -PathType Leaf
        $entries[$relative]=@{ exists=$exists; tracked=$tracked.Contains($relative); sha256=if ($exists) { (Get-FileHash -LiteralPath $full -Algorithm SHA256).Hash.ToLowerInvariant() } else { $null } }
    }
    return @{head=$head; index_sha256=(Get-HandoffTextHash $index); entries=$entries}
}

function Compare-HandoffSnapshot {
    param([Parameter(Mandatory)][hashtable]$Before, [Parameter(Mandatory)][hashtable]$After)
    if ($Before.head -cne $After.head) { [pscustomobject]@{path='@head';operation='update'} }
    if ($Before.index_sha256 -cne $After.index_sha256) { [pscustomobject]@{path='@index';operation='update'} }
    $keys=@(@($Before.entries.Keys)+@($After.entries.Keys) | Sort-Object -Unique)
    foreach ($key in $keys) {
        $old=if ($Before.entries.Contains($key)) { $Before.entries[$key] } else { $null }
        $new=if ($After.entries.Contains($key)) { $After.entries[$key] } else { $null }
        if (!$old -or !$new -or $old.exists -ne $new.exists -or $old.sha256 -cne $new.sha256) {
            [pscustomobject]@{path=$key;operation=if (!$old) {'create'} elseif (!$new -or !$new.exists) {'delete'} else {'update'}}
        }
    }
}

function Get-HandoffDirectory {
    param([string]$TaskId)
    $id=[guid]::Empty
    if (![guid]::TryParseExact($TaskId,'D',[ref]$id)) { throw 'Invalid task UUID.' }
    return Assert-HandoffPhysicalPath (Join-Path $script:WorkspaceRoot ('.ai/handoff/tasks/'+$id.ToString()))
}

function Write-HandoffJson {
    param([string]$Path, [object]$Value)
    $full=Assert-HandoffPhysicalPath $Path
    New-Item -ItemType Directory -Path (Split-Path $full) -Force | Out-Null
    $temp=$full+'.'+[guid]::NewGuid().ToString('N')+'.tmp'
    try {
        [IO.File]::WriteAllText($temp,($Value | ConvertTo-Json -Depth 30),[Text.UTF8Encoding]::new($false))
        if ([IO.File]::Exists($full)) { [IO.File]::Replace($temp,$full,[NullString]::Value) }
        else { [IO.File]::Move($temp,$full) }
    } finally { if ([IO.File]::Exists($temp)) { [IO.File]::Delete($temp) } }
}

function Get-HandoffWriteLock {
    $path=Assert-HandoffPhysicalPath (Join-Path $script:WorkspaceRoot '.ai/handoff/control.lock')
    New-Item -ItemType Directory (Split-Path $path) -Force | Out-Null
    return [IO.File]::Open($path,[IO.FileMode]::OpenOrCreate,[IO.FileAccess]::ReadWrite,[IO.FileShare]::None)
}

function Read-HandoffState {
    param([string]$TaskId)
    $directory=Get-HandoffDirectory $TaskId
    $statePath=Assert-HandoffPhysicalPath (Join-Path $directory 'state.json')
    $state=Get-Content -LiteralPath $statePath -Raw | ConvertFrom-Json -AsHashtable
    if ($state -isnot [Collections.IDictionary] -or $state.task_id -ne $TaskId -or $state.state -cnotin @('draft','handoff_ready') -or $state.owner -cne 'none' -or $state.revision -isnot [long] -or $state.revision -lt 1) { throw 'Invalid or unsupported H1 state.' }
    $taskPath=Join-Path $directory 'task.json'
    $null=Read-HandoffTask $taskPath
    if ((Get-FileHash -LiteralPath $taskPath -Algorithm SHA256).Hash -ine $state.task_sha256) { throw 'Task changed after creation.' }
    return $state
}

function New-HandoffTask {
    param([Parameter(Mandatory)][string]$TaskPath)
    $task=Read-HandoffTask $TaskPath
    $directory=Get-HandoffDirectory $task.task_id
    $lock=Get-HandoffWriteLock
    try {
        $activePath=Join-Path $script:WorkspaceRoot '.ai/handoff/active.json'
        if (Test-Path -LiteralPath $directory) { throw 'Task already exists; refusing to overwrite it.' }
        if (Test-Path -LiteralPath $activePath) { throw 'An active task already exists; H1 does not replace it.' }
        Write-HandoffJson (Join-Path $directory 'task.json') $task
        $state=@{task_id=$task.task_id;state='draft';owner='none';revision=1;task_sha256=(Get-FileHash (Join-Path $directory 'task.json')).Hash.ToLowerInvariant();updated_at=[DateTimeOffset]::UtcNow.ToString('o')}
        Write-HandoffJson (Join-Path $directory 'state.json') $state
        Write-HandoffJson $activePath @{task_id=$task.task_id}
        return $state
    } finally { $lock.Dispose() }
}

function Prepare-HandoffTask {
    param([Parameter(Mandatory)][string]$TaskId, [switch]$ConfirmWriterStopped)
    if (!$ConfirmWriterStopped) { throw 'Confirm the current writer has stopped before preparing.' }
    $directory=Get-HandoffDirectory $TaskId
    $lock=Get-HandoffWriteLock
    try {
        $state=Read-HandoffState $TaskId
        if ($state.state -cne 'draft') { throw 'Only draft can be prepared in H1.' }
        $backupRoot=Assert-HandoffPhysicalPath (Join-Path $directory 'preimages')
        $baselinePath=Assert-HandoffPhysicalPath (Join-Path $directory 'baseline.json')
        if ((Test-Path -LiteralPath $backupRoot) -or (Test-Path -LiteralPath $baselinePath)) { throw 'Partial checkpoint already exists; preserve it for manual recovery.' }
        $task=Read-HandoffTask (Join-Path $directory 'task.json')
        $snapshot=Get-HandoffSnapshot
        New-Item -ItemType Directory $backupRoot | Out-Null
        foreach ($relative in $task.allowed_paths) {
            $source=Resolve-HandoffPath $relative
            if (Invoke-HandoffGit @('check-ignore','--',$relative.Replace('\','/')) -AllowNoMatch) { throw 'Target is ignored by Git.' }
            if (Test-Path -LiteralPath $source -PathType Leaf) {
                # Ignore-listed files cannot become invisible modification targets.
                $key=$relative.Replace('\','/')
                if (!$snapshot.entries.Contains($key)) { throw 'Target is ignored by Git or excluded from snapshots.' }
                $destination=Assert-HandoffPhysicalPath (Join-Path $backupRoot $key)
                New-Item -ItemType Directory (Split-Path $destination) -Force | Out-Null
                Copy-Item -LiteralPath $source -Destination $destination
                if ((Get-FileHash -LiteralPath $destination).Hash -ine $snapshot.entries[$key].sha256) { throw 'Target changed while copying preimage.' }
            }
        }
        Write-HandoffJson $baselinePath $snapshot
        if (@(Compare-HandoffSnapshot $snapshot (Get-HandoffSnapshot)).Count) { throw 'Workspace changed while preparing; checkpoint retained.' }
        $state.state='handoff_ready'; $state.revision++; $state.updated_at=[DateTimeOffset]::UtcNow.ToString('o')
        Write-HandoffJson (Join-Path $directory 'state.json') $state
        return $state
    } finally { $lock.Dispose() }
}

function Get-HandoffStatus {
    param([string]$TaskId)
    if (!$TaskId) {
        $activePath=Assert-HandoffPhysicalPath (Join-Path $script:WorkspaceRoot '.ai/handoff/active.json')
        if (!(Test-Path -LiteralPath $activePath)) { return @{state='none';owner='none';task_id=$null} }
        $TaskId=(Get-Content -LiteralPath $activePath -Raw | ConvertFrom-Json -AsHashtable).task_id
    }
    $state=Read-HandoffState $TaskId
    $result=@{}+$state
    if ($state.state -eq 'handoff_ready') {
        $path=Assert-HandoffPhysicalPath (Join-Path (Get-HandoffDirectory $TaskId) 'baseline.json')
        $baseline=Get-Content -LiteralPath $path -Raw | ConvertFrom-Json -AsHashtable -Depth 30
        $changes=@(Compare-HandoffSnapshot $baseline (Get-HandoffSnapshot))
        $result.baseline_matches=($changes.Count -eq 0); $result.changed_paths=@($changes | ForEach-Object path)
    }
    return $result
}

Export-ModuleMember -Function Read-HandoffTask, Resolve-HandoffPath, Get-HandoffSnapshot, Compare-HandoffSnapshot, New-HandoffTask, Prepare-HandoffTask, Get-HandoffStatus
