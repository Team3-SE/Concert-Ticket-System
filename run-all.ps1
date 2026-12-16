# Runs the renumbered Performance Test Case Specification (PERF-001 to PERF-007).
# Example: .\run-all.ps1 -ConcertId 123 -ZoneId 456 -RefreshSessions
param(
    [string]$BaseUrl = "http://127.0.0.1:8080",
    [Parameter(Mandatory = $true)][int]$ConcertId,
    [Parameter(Mandatory = $true)][int]$ZoneId,
    [int]$RunNo = 1,
    [string]$SessionsFile = "k6-sessions.json",
    [switch]$RefreshSessions
)

$runnerArgs = @(
    '-BaseUrl', $BaseUrl,
    '-ConcertId', $ConcertId,
    '-ZoneId', $ZoneId,
    '-RunNo', $RunNo,
    '-SessionsFile', $SessionsFile,
    '-Cases', 'all'
)
if ($RefreshSessions) { $runnerArgs += '-RefreshSessions' }

& (Join-Path $PSScriptRoot 'run-k6.ps1') @runnerArgs
exit $LASTEXITCODE
