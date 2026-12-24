# Runs Performance Test Case Specification V1.15.0 (PERF-001 to PERF-007).
# Example: .\run-all.ps1 -ConcertId 14 -ZoneId 40 -RefreshSessions
param(
    [string]$BaseUrl = "http://dekdee2.informatics.buu.ac.th:9171",
    [string]$PaymockUrl = "",
    [Parameter(Mandatory = $true)][int]$ConcertId,
    [Parameter(Mandatory = $true)][int]$ZoneId,
    [int]$RunNo = 1,
    [string]$SessionsFile = "k6-sessions.json",
    [switch]$RefreshSessions,
    [switch]$EnableBrowserProbe
)

$runnerArgs = @(
    '-BaseUrl', $BaseUrl,
    '-ConcertId', $ConcertId,
    '-ZoneId', $ZoneId,
    '-RunNo', $RunNo,
    '-SessionsFile', $SessionsFile,
    '-Cases', 'all'
)
if ($PaymockUrl) { $runnerArgs += @('-PaymockUrl', $PaymockUrl) }
if ($RefreshSessions) { $runnerArgs += '-RefreshSessions' }
if ($EnableBrowserProbe) { $runnerArgs += '-EnableBrowserProbe' }

& (Join-Path $PSScriptRoot 'run-k6.ps1') @runnerArgs
exit $LASTEXITCODE
