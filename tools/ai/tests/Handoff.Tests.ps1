[CmdletBinding()]
param([ValidateSet('Contract', 'Snapshot', 'All')][string]$Group = 'All')

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$project = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../../..'))
$fixture = Join-Path $project ('.ai/handoff/runtime/tests/' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $fixture -Force | Out-Null
$script:passed = 0
function Assert-True([bool]$Condition, [string]$Message) {
    if (!$Condition) { throw $Message }
}
function Assert-Rejected([scriptblock]$Action) {
    $rejected = $false
    try { & $Action | Out-Null } catch { $rejected = $true }
    Assert-True $rejected 'Expected rejection, but operation succeeded'
}
function Test-Case([string]$Name, [scriptblock]$Action) {
    & $Action
    $script:passed++
    Write-Output "PASS $Name"
}
function New-TestTask {
    return @{
        schema_version = 1; task_id = [guid]::NewGuid().ToString(); title = '測試任務';
        objective = '只修改測試檔'; allowed_paths = @('sample.php');
        operations = @('create', 'update'); acceptance = @('語法正確');
        verification = @(@{ id = 'git-diff-check' }); timeout_seconds = 900
    }
}
function Write-TestTask([hashtable]$Task) {
    $path = Join-Path $fixture 'task-input.json'
    $Task | ConvertTo-Json -Depth 12 | Set-Content -LiteralPath $path -Encoding utf8NoBOM
    return $path
}
try {
    $module = Import-Module (Join-Path $PSScriptRoot '../Handoff.psm1') -Force -PassThru -DisableNameChecking
    # Private test context is always a descendant of the production workspace.
    & $module { param($Root) $script:WorkspaceRoot = $Root } $fixture
    if ($Group -in @('Contract', 'All')) {
        Test-Case 'valid task and Unicode path' {
            $task = New-TestTask
            $task.allowed_paths = @('資料/測試 檔.php')
            $actual = Read-HandoffTask (Write-TestTask $task)
            Assert-True ($actual.task_id -eq $task.task_id) 'Task ID changed'
        }
        foreach ($case in @('schema', 'uuid', 'paths', 'acceptance', 'timeout', 'verification', 'operation', 'unknown')) {
            Test-Case "invalid task: $case" {
                $task = New-TestTask
                switch ($case) {
                    schema { $task.schema_version = 2 }
                    uuid { $task.task_id = 'not-a-uuid' }
                    paths { $task.allowed_paths = @() }
                    acceptance { $task.acceptance = @() }
                    timeout { $task.timeout_seconds = 901 }
                    verification { $task.verification = @(@{id='shell';cmd='whoami'}) }
                    operation { $task.operations = @('delete') }
                    unknown { $task.workspace_root = 'E:\' }
                }
                Assert-Rejected { Read-HandoffTask (Write-TestTask $task) }
            }
        }
        foreach ($path in @('../escape.php', 'E:\outside.php', '\\server\share\x', '\\?\E:\x', 'x.php:stream', 'x/../y.php', '.GIT/config', '.CoDeX/config.toml', '.agents/a', '.AI/handoff/state.json', 'TOOLS/AI/Handoff.ps1', 'src/.env', 'src/.env.backup', 'auth.json', 'private.pem', 'a./b.php', 'CON.php', 'a/*.php')) {
            Test-Case "unsafe path: $path" { Assert-Rejected { Resolve-HandoffPath $path } }
        }
        Test-Case 'duplicate paths ignoring case' {
            $task=New-TestTask; $task.allowed_paths=@('A.php','a.php')
            Assert-Rejected { Read-HandoffTask (Write-TestTask $task) }
        }
        Test-Case 'verification rejects executable text' {
            $task=New-TestTask; $task.verification=@(@{id='git-diff-check';cmd='whoami'})
            Assert-Rejected { Read-HandoffTask (Write-TestTask $task) }
        }
        Test-Case 'verification paths are checked' {
            $task=New-TestTask; $task.verification=@(@{id='phpunit-files';paths=@('../escape.php')})
            Assert-Rejected { Read-HandoffTask (Write-TestTask $task) }
        }
        Test-Case 'stored task ID matches directory' {
            $task=New-TestTask
            $dir=Join-Path $fixture ('.ai/handoff/tasks/'+[guid]::NewGuid().ToString())
            New-Item -ItemType Directory $dir -Force | Out-Null
            $task | ConvertTo-Json -Depth 8 | Set-Content (Join-Path $dir 'task.json')
            Assert-Rejected { Read-HandoffTask (Join-Path $dir 'task.json') }
        }
        Test-Case 'junction and nonexistent child rejected' {
            $destination=Join-Path $fixture 'real'
            New-Item -ItemType Directory $destination | Out-Null
            $link=Join-Path $fixture 'link'
            New-Item -ItemType Junction -Path $link -Target $destination | Out-Null
            try { Assert-Rejected { Resolve-HandoffPath 'link/new.php' } }
            finally { [IO.Directory]::Delete($link) }
        }
        Test-Case 'malformed JSON rejected' {
            $path=Join-Path $fixture 'bad.json'; Set-Content $path '{'
            Assert-Rejected { Read-HandoffTask $path }
        }
        Test-Case 'nested control paths and short-name aliases rejected' {
            foreach ($path in @('src/.git/config','src/.codex/config.toml','TOOLS~1/ai/Handoff.ps1')) {
                Assert-Rejected { Resolve-HandoffPath $path }
            }
        }
        Test-Case 'sensitive JSON cannot be a task input' {
            $path=Join-Path $fixture '.env.json'
            (New-TestTask) | ConvertTo-Json -Depth 8 | Set-Content $path
            Assert-Rejected { Read-HandoffTask $path }
        }
    }
    if ($Group -in @('Snapshot', 'All')) {
        # An independent, uncommitted repository; never stage the real project.
        & git -C $fixture init --quiet
        if ($LASTEXITCODE) { throw 'Fixture git init failed' }
        Set-Content -LiteralPath (Join-Path $fixture '.gitignore') '/.ai/handoff/'
        $sample=Join-Path $fixture 'sample.php'
        Set-Content -LiteralPath $sample '<?php echo 1;'
        & git -C $fixture add -- sample.php .gitignore
        if ($LASTEXITCODE) { throw 'Fixture git add failed' }
        Test-Case 'snapshot preserves dirty and Unicode untracked content' {
            Set-Content -LiteralPath $sample '<?php echo 2;'
            Set-Content -LiteralPath (Join-Path $fixture '未追蹤 檔.php') '<?php echo 3;'
            Set-Content -LiteralPath (Join-Path $fixture '.env') 'PRIVATE_FIXTURE_VALUE'
            $snapshot=Get-HandoffSnapshot
            Assert-True ($snapshot.entries.Contains('sample.php')) 'Missing tracked file'
            Assert-True ($snapshot.entries.Contains('未追蹤 檔.php')) 'Missing Unicode file'
            Assert-True $snapshot.entries['sample.php'].tracked 'Missing tracked classification'
            Assert-True (!$snapshot.entries['未追蹤 檔.php'].tracked) 'Wrong untracked classification'
            Assert-True (!$snapshot.entries.Contains('.env')) 'Sensitive file collected'
            Assert-True ((Get-Content $sample -Raw).Contains('echo 2')) 'Dirty file overwritten'
        }
        Test-Case 'snapshot detects deletion, index-only and HEAD differences' {
            $before=Get-HandoffSnapshot
            Remove-Item -LiteralPath $sample
            $after=Get-HandoffSnapshot
            Assert-True (@(Compare-HandoffSnapshot $before $after).Count -gt 0) 'Deletion missed'
            Set-Content -LiteralPath $sample '<?php echo 2;'
            $before=Get-HandoffSnapshot
            & git -C $fixture add -- sample.php
            $after=Get-HandoffSnapshot
            Assert-True (@(Compare-HandoffSnapshot $before $after | Where-Object path -eq '@index').Count -eq 1) 'Index change missed'
            $after.head='different-head'
            Assert-True (@(Compare-HandoffSnapshot $before $after | Where-Object path -eq '@head').Count -eq 1) 'HEAD change missed'
        }
        Test-Case 'NewTask and Prepare preserve preimage and reject duplicates' {
            $task=New-TestTask
            $inputPath=Write-TestTask $task
            $state=New-HandoffTask $inputPath
            Assert-True ($state.state -eq 'draft') 'Wrong initial state'
            Assert-Rejected { New-HandoffTask $inputPath }
            Assert-Rejected { Prepare-HandoffTask $task.task_id }
            $state=Prepare-HandoffTask $task.task_id -ConfirmWriterStopped
            Assert-True ($state.state -eq 'handoff_ready') 'Not ready'
            $backup=Join-Path $fixture ('.ai/handoff/tasks/'+$task.task_id+'/preimages/sample.php')
            Assert-True ((Get-Content $backup -Raw).Contains('echo 2')) 'Preimage is not dirty content'
            $status=Get-HandoffStatus
            Assert-True $status.baseline_matches 'Baseline mismatched without changes'
            $unchanged=Get-Content (Join-Path $fixture ('.ai/handoff/tasks/'+$task.task_id+'/state.json')) -Raw
            Get-HandoffStatus | Out-Null
            Assert-True ((Get-Content (Join-Path $fixture ('.ai/handoff/tasks/'+$task.task_id+'/state.json')) -Raw) -ceq $unchanged) 'Status mutated state'
            Set-Content $sample '<?php echo 9;'
            Assert-True (!(Get-HandoffStatus).baseline_matches) 'Post-prepare edit missed'
            Assert-Rejected { Prepare-HandoffTask $task.task_id -ConfirmWriterStopped }
            Assert-True ((Get-Content $backup -Raw).Contains('echo 2')) 'Original backup replaced'
        }
        Test-Case 'tampered task and malformed state rejected' {
            $status=Get-HandoffStatus
            $taskDir=Join-Path $fixture ('.ai/handoff/tasks/'+$status.task_id)
            $taskPath=Join-Path $taskDir 'task.json'
            $original=Get-Content $taskPath -Raw
            Set-Content $taskPath ($original+' ')
            Assert-Rejected { Get-HandoffStatus }
            [IO.File]::WriteAllText($taskPath,$original,[Text.UTF8Encoding]::new($false))
            Set-Content (Join-Path $taskDir 'state.json') '{'
            Assert-Rejected { Get-HandoffStatus }
        }
        Test-Case 'snapshot refuses junction without collecting target' {
            New-Item -ItemType Directory (Join-Path $fixture 'real') -Force | Out-Null
            $link=Join-Path $fixture 'source-link'
            New-Item -ItemType Junction -Path $link -Target (Join-Path $fixture 'real') -Force | Out-Null
            # Git may skip junction traversal; resolver still must reject it explicitly.
            try { Assert-Rejected { Resolve-HandoffPath 'source-link/new.php' } }
            finally { [IO.Directory]::Delete($link) }
        }
        Test-Case 'ignored new target cannot be prepared' {
            $second=Join-Path $fixture 'ignored-case'
            New-Item -ItemType Directory $second | Out-Null
            & git -C $second init --quiet
            Set-Content (Join-Path $second '.gitignore') @('/.ai/handoff/','/excluded/')
            & $module { param($Root) $script:WorkspaceRoot=$Root } $second
            try {
                $task=New-TestTask; $task.allowed_paths=@('excluded/new.php')
                $path=Join-Path $second 'input.json'
                $task | ConvertTo-Json -Depth 8 | Set-Content $path
                New-HandoffTask $path | Out-Null
                Assert-Rejected { Prepare-HandoffTask $task.task_id -ConfirmWriterStopped }
            } finally { & $module { param($Root) $script:WorkspaceRoot=$Root } $fixture }
        }
    }
    Write-Output "RESULT: $script:passed passed"
} finally {
    # Resolved fixture is checked before recursive cleanup; no caller-supplied path.
    $parent = [IO.Path]::GetFullPath((Join-Path $project '.ai/handoff/runtime/tests')) + [IO.Path]::DirectorySeparatorChar
    if ($fixture.StartsWith($parent, [StringComparison]::OrdinalIgnoreCase) -and (Test-Path -LiteralPath $fixture)) {
        Remove-Item -LiteralPath $fixture -Recurse -Force
    }
}
