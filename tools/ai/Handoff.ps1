[CmdletBinding()]
param(
    [Parameter(Mandatory)][ValidateSet('NewTask','Prepare','Status')][string]$Action,
    [string]$TaskPath,
    [string]$TaskId,
    [switch]$ConfirmWriterStopped
)
$ErrorActionPreference='Stop'
Import-Module (Join-Path $PSScriptRoot 'Handoff.psm1') -Force -DisableNameChecking
$result=switch ($Action) {
    NewTask {
        if (!$TaskPath) { throw 'NewTask requires -TaskPath.' }
        New-HandoffTask ([IO.Path]::GetFullPath($TaskPath))
    }
    Prepare {
        if (!$TaskId) { throw 'Prepare requires -TaskId.' }
        Prepare-HandoffTask $TaskId -ConfirmWriterStopped:$ConfirmWriterStopped
    }
    Status { Get-HandoffStatus $TaskId }
}
$result | ConvertTo-Json -Depth 30
